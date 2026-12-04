#!/usr/bin/env python3
"""Run all Semgrep registry rules and make only reviewed findings non-blocking.

The JSON review policy is deliberately separate from Semgrep rule configuration.
A finding must match the rule, path, line and reviewed Git blob IDs. Any change
in a guarded source file requires re-review. Only known informational
registry compatibility notices are non-blocking; scanner failures stay fatal.
"""

import hashlib
import json
import re
import sys
from pathlib import Path, PurePosixPath

ROOT = Path(__file__).resolve().parents[2]
POLICY = ROOT / ".github/semgrep-false-positives.json"


def valid_path(path):
    return (
        isinstance(path, str)
        and bool(path)
        and not PurePosixPath(path).is_absolute()
        and ".." not in PurePosixPath(path).parts
        and PurePosixPath(path).as_posix() == path
    )


def git_blob(path):
    raw = path.read_bytes()
    return hashlib.sha1(f"blob {len(raw)}\0".encode() + raw, usedforsecurity=False).hexdigest()


def reviewed_findings(policy, root):
    if set(policy) != {"reviewed_blobs", "findings"}:
        raise ValueError("Invalid review policy keys")
    blobs = policy["reviewed_blobs"]
    if not isinstance(blobs, dict) or not isinstance(policy["findings"], list):
        raise ValueError("Invalid review policy types")
    unchanged = {}
    # Public Git object IDs are grouped in eight-digit segments so generic
    # credential detectors do not mistake them for API keys.
    for path, digest in blobs.items():
        if (
            not valid_path(path)
            or not isinstance(digest, str)
            or not re.fullmatch(r"[0-9a-f]{8}(?::[0-9a-f]{8}){4}", digest)
        ):
            raise ValueError("Invalid reviewed blob")
        source = root / path
        try:
            expected = digest.replace(":", "")
            unchanged[path] = source.resolve().is_relative_to(root.resolve()) and git_blob(source) == expected
        except OSError:
            unchanged[path] = False
    reviews = {}
    seen = set()
    for entry in policy["findings"]:
        if set(entry) != {"rule", "path", "line", "depends_on", "reason"}:
            raise ValueError("Invalid finding review keys")
        rule, path, line = entry["rule"], entry["path"], entry["line"]
        reason, dependencies = entry["reason"], entry["depends_on"]
        if (
            not isinstance(rule, str)
            or not rule
            or not valid_path(path)
            or type(line) is not int
            or line < 1
            or not isinstance(reason, str)
            or not reason.strip()
            or not isinstance(dependencies, list)
            or not all(valid_path(dep) for dep in dependencies)
        ):
            raise ValueError("Invalid finding review")
        key = (rule, path, line)
        if key in seen or any(dep not in blobs for dep in [path, *dependencies]):
            raise ValueError("Duplicate review or missing reviewed blob")
        seen.add(key)
        if all(unchanged[dep] for dep in [path, *dependencies]):
            reviews[key] = reason
    return reviews


# Semgrep's JSON error type is either a string or a tagged two-element array.
# See semgrep-interfaces/semgrep_output_v1.jsonschema (error_type/error_severity).
KNOWN_DIAGNOSTIC_TYPES = frozenset(
    {
        "IncompatibleRule",
        "Incompatible rule",
        "PartialParsing",
        "PatternParseError",
        "Pattern parse error",
        "Lexical error",
        "Syntax error",
        "Other syntax error",
        "AST builder error",
        "Rule parse error",
        "SemgrepWarning",
        "SemgrepError",
        "InvalidRuleSchemaError",
        "UnknownLanguageError",
        "Invalid YAML",
        "Internal matching error",
        "Semgrep match found",
        "Too many matches",
        "Fatal error",
        "Timeout",
        "Out of memory",
        "Fixpoint timeout",
        "Stack overflow",
        "Timeout during interfile analysis",
        "OOM during interfile analysis",
        "Missing plugin",
        "DependencyResolutionError",
    }
)


# Scanner output is untrusted. Only bounded identifiers and relative paths are
# suitable for public logs; never extract location information from free text.
def safe_rule(rule):
    return isinstance(rule, str) and re.fullmatch(r"[A-Za-z0-9_][A-Za-z0-9_.-]{0,255}", rule) is not None


def safe_path(path):
    return valid_path(path) and path != "." and re.fullmatch(r"[A-Za-z0-9_./-]{1,512}", path) is not None


def safe_line(line):
    return type(line) is int and 1 <= line <= 2**31 - 1


def diagnostic_location(error, payload):
    """Extract only structured CLI error metadata (never message or source text)."""
    fields = []
    rule = error.get("rule_id")
    if rule is None and isinstance(payload, dict):
        rule = payload.get("rule_id")
    if safe_rule(rule):
        fields.append(f"rule={rule}")
    path = error.get("path")
    if safe_path(path):
        fields.append(f"path={path}")
    spans = error.get("spans")
    if isinstance(spans, list):
        for span in spans[:10]:
            if not isinstance(span, dict) or not safe_path(span.get("file")):
                continue
            start = span.get("start")
            line = start.get("line") if isinstance(start, dict) else None
            location = span["file"]
            if safe_line(line):
                location += f":{line}"
            fields.append(f"span={location}")
        if len(spans) > 10:
            fields.append(f"additional spans={len(spans) - 10}")
    return "; ".join(fields) or "rule/path unavailable"


def diagnostic(error):
    """Return a safe description and whether this notice may be non-blocking."""
    if not isinstance(error, dict):
        return "malformed diagnostic", False
    level = error.get("level")
    code = error.get("code")
    kind = error.get("type")
    payload = None
    if isinstance(kind, list) and len(kind) == 2:
        kind, payload = kind
    if not isinstance(kind, str) or kind not in KNOWN_DIAGNOSTIC_TYPES:
        kind = "unknown type"
    if level not in ("error", "warn", "info"):
        level = "unknown level"
    if type(code) is not int or not 0 <= code <= 255:
        return f"{level}: {kind} (invalid code); {diagnostic_location(error, payload)}", False
    # Incompatible registry rules are reported as informational version-gating
    # notices. Do not treat warnings as harmless: --strict makes them fatal.
    # No parse errors, timeouts, unknown types or malformed notices are allowed.
    allowed = (
        level == "info"
        and kind == "IncompatibleRule"
        and isinstance(payload, dict)
        and all(isinstance(payload.get(field), str) and payload[field] for field in ("rule_id", "this_version"))
        and any(isinstance(payload.get(field), str) and payload[field] for field in ("min_version", "max_version"))
    )
    return f"{level}: {kind} (code {code}); {diagnostic_location(error, payload)}", allowed


def classify(report, reviews, returncode):
    if type(returncode) is not int or not 0 <= returncode <= 255:
        raise ValueError("Invalid Semgrep exit status")
    print(f"Semgrep scanner exit status: {returncode}", file=sys.stderr)
    if not isinstance(report, dict) or not isinstance(report.get("errors"), list):
        raise ValueError("Invalid Semgrep report")
    diagnostics = [diagnostic(error) for error in report["errors"]]
    # Never print arbitrary scanner messages, source snippets or span contents.
    for description, allowed in diagnostics:
        disposition = "INFO (registry rule version mismatch)" if allowed else "BLOCKING SCANNER DIAGNOSTIC"
        print(f"{disposition}: {description}", file=sys.stderr)
    failures = sum(not allowed for _, allowed in diagnostics)
    print(f"Semgrep diagnostics: {failures} blocking, {len(diagnostics) - failures} informational", file=sys.stderr)

    # A scanner failure must still fail CI, but any available findings are useful
    # for debugging. Report them before enforcing the scanner exit conditions.
    results = report.get("results")
    if not isinstance(results, list):
        raise ValueError("Invalid Semgrep results")
    reviewed, blocking = [], []
    remaining = dict(reviews)
    malformed = 0
    for finding in results:
        if not isinstance(finding, dict) or not isinstance(finding.get("start"), dict):
            malformed += 1
            continue
        rule, path, line = finding.get("check_id"), finding.get("path"), finding["start"].get("line")
        if not safe_rule(rule) or not safe_path(path) or not safe_line(line):
            malformed += 1
            continue
        key = (rule, path, line)
        reason = remaining.pop(key, None)
        if reason is None:
            blocking.append(key)
        else:
            reviewed.append((key, reason))
    # Review reasons remain in the policy file, not in the public diagnostic log.
    for (rule, path, line), _ in reviewed:
        print(f"REVIEWED FALSE POSITIVE: {path}:{line}: {rule}", file=sys.stderr)
    for rule, path, line in blocking:
        print(f"BLOCKING: {path}:{line}: {rule}", file=sys.stderr)
    print(
        f"Semgrep findings: {len(reviewed)} reviewed, {len(blocking)} blocking, {malformed} malformed",
        file=sys.stderr,
    )
    if returncode not in (0, 1):
        raise ValueError(f"Semgrep exited with scanner failure {returncode}")
    if failures:
        raise ValueError(f"Semgrep reported {failures} blocking scanner diagnostic(s)")
    if malformed:
        raise ValueError("Invalid Semgrep finding location")
    if returncode != int(bool(results)):
        raise ValueError("Semgrep exit status and results disagree")
    return reviewed, blocking


def main():
    if len(sys.argv) != 3:
        print("Usage: ci_semgrep.py REPORT EXIT_STATUS", file=sys.stderr)
        return 2
    try:
        returncode = int(sys.argv[2])
        if not 0 <= returncode <= 255:
            raise ValueError("Invalid Semgrep exit status")
        reviews = reviewed_findings(json.loads(POLICY.read_text(encoding="utf-8")), ROOT)
    except (OSError, ValueError, KeyError, TypeError):
        print("Semgrep review failed: invalid policy or exit status", file=sys.stderr)
        return 2
    try:
        report = json.loads(Path(sys.argv[1]).read_text(encoding="utf-8"))
    except (OSError, ValueError):
        print(f"Semgrep scanner exit status: {returncode}", file=sys.stderr)
        print("Semgrep review failed: missing or invalid scanner JSON", file=sys.stderr)
        return 2
    try:
        _, blocking = classify(report, reviews, returncode)
    except ValueError as exc:
        # classify raises only fixed messages and validated numeric counts/status.
        print(f"Semgrep review failed: {exc}", file=sys.stderr)
        return 2
    return int(bool(blocking))


if __name__ == "__main__":
    sys.exit(main())
