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
        return f"{level}: {kind} (invalid code)", False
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
    return f"{level}: {kind} (code {code})", allowed


def classify(report, reviews, returncode):
    if not isinstance(report, dict) or not isinstance(report.get("errors"), list):
        raise ValueError("Invalid Semgrep report")
    diagnostics = [diagnostic(error) for error in report["errors"]]
    # Never print message, long_msg, source spans, or other arbitrary scanner
    # data: they may contain source snippets or credentials.
    for description, allowed in diagnostics:
        disposition = "INFO (registry rule version mismatch)" if allowed else "BLOCKING SCANNER DIAGNOSTIC"
        print(f"{disposition}: {description}", file=sys.stderr)
    if returncode not in (0, 1):
        raise ValueError(f"Semgrep exited with scanner failure {returncode}")
    failures = sum(not allowed for _, allowed in diagnostics)
    if failures:
        raise ValueError(f"Semgrep reported {failures} blocking scanner diagnostic(s)")
    results = report.get("results")
    if not isinstance(results, list) or returncode != int(bool(results)):
        raise ValueError("Semgrep exit status and results disagree")
    reviewed, blocking = [], []
    remaining = dict(reviews)
    for finding in results:
        rule, path, line = finding["check_id"], finding["path"], finding["start"]["line"]
        if not isinstance(rule, str) or not valid_path(path) or type(line) is not int or line < 1:
            raise ValueError("Invalid Semgrep finding location")
        key = (rule, path, line)
        reason = remaining.pop(key, None)
        if reason is None:
            blocking.append(key)
        else:
            reviewed.append((key, reason))
    return reviewed, blocking


def main():
    try:
        reviews = reviewed_findings(json.loads(POLICY.read_text(encoding="utf-8")), ROOT)
        if len(sys.argv) != 3:
            raise ValueError("Usage: ci_semgrep.py REPORT EXIT_STATUS")
        report = json.loads(Path(sys.argv[1]).read_text(encoding="utf-8"))
        reviewed, blocking = classify(report, reviews, int(sys.argv[2]))
    except (OSError, ValueError, KeyError, TypeError) as exc:
        print(f"Semgrep review failed: {exc}", file=sys.stderr)
        return 2
    for (rule, path, line), reason in reviewed:
        print(f"REVIEWED FALSE POSITIVE: {path}:{line}: {rule}\n  {reason}")
    for rule, path, line in blocking:
        print(f"BLOCKING: {path}:{line}: {rule}")
    print(f"Semgrep: {len(reviewed)} reviewed, {len(blocking)} blocking")
    return int(bool(blocking))


if __name__ == "__main__":
    sys.exit(main())
