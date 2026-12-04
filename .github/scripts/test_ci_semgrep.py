"""Review policy must not hide new findings or scanner failures."""

import contextlib
import io
import json
import subprocess
import sys
import tempfile
import unittest
from pathlib import Path

from ci_semgrep import POLICY, classify, diagnostic, git_blob, reviewed_findings

RULE = "php.lang.security.injection.echoed-request.echoed-request"
PATH = "src/example.php"
HELPER = "src/helper.php"
KEY = (RULE, PATH, 10)


def grouped_blob(path):
    digest = git_blob(path)
    return ":".join(digest[i : i + 8] for i in range(0, 40, 8))


def finding(rule=RULE, path=PATH, line=10):
    return {"check_id": rule, "path": path, "start": {"line": line}}


class SemgrepReviewTests(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.root = Path(self.temp.name)
        (self.root / "src").mkdir()
        for path in (PATH, HELPER):
            (self.root / path).write_text("reviewed\n", encoding="utf-8")
        self.policy = {
            "reviewed_blobs": {path: grouped_blob(self.root / path) for path in (PATH, HELPER)},
            "findings": [{"rule": RULE, "path": PATH, "line": 10, "depends_on": [HELPER], "reason": "Escaped output"}],
        }

    def reviews(self):
        return reviewed_findings(self.policy, self.root)

    def test_exact_review_is_nonblocking(self):
        reviewed, blocking = classify({"results": [finding()], "errors": []}, self.reviews(), 1)
        self.assertEqual(reviewed, [(KEY, "Escaped output")])
        self.assertEqual(blocking, [])

    def test_new_finding_same_file_and_rule_blocks(self):
        reviewed, blocking = classify({"results": [finding(), finding(line=11)], "errors": []}, self.reviews(), 1)
        self.assertEqual(len(reviewed), 1)
        self.assertEqual(blocking, [(RULE, PATH, 11)])

    def test_other_rule_and_path_block(self):
        results = [finding(rule="new.rule"), finding(path="src/other.php")]
        self.assertEqual(len(classify({"results": results, "errors": []}, self.reviews(), 1)[1]), 2)

    def test_duplicate_match_blocks(self):
        reviewed, blocking = classify({"results": [finding(), finding()], "errors": []}, self.reviews(), 1)
        self.assertEqual(len(reviewed), 1)
        self.assertEqual(blocking, [KEY])

    def test_changed_source_or_helper_invalidates_review(self):
        for path in (PATH, HELPER):
            with self.subTest(path=path):
                source = self.root / path
                source.write_text("changed\n", encoding="utf-8")
                self.assertEqual(self.reviews(), {})
                self.assertEqual(classify({"results": [finding()], "errors": []}, self.reviews(), 1)[1], [KEY])
                source.write_text("reviewed\n", encoding="utf-8")

    def test_missing_helper_invalidates_review(self):
        (self.root / HELPER).unlink()
        self.assertEqual(self.reviews(), {})

    def test_duplicate_review_is_rejected(self):
        self.policy["findings"].append(self.policy["findings"][0])
        with self.assertRaises(ValueError):
            self.reviews()

    def test_missing_blob_is_rejected(self):
        del self.policy["reviewed_blobs"][HELPER]
        with self.assertRaises(ValueError):
            self.reviews()

    def test_scanner_error_is_not_suppressed(self):
        with self.assertRaises(ValueError):
            classify({"results": [finding()], "errors": [{"message": "parse error"}]}, self.reviews(), 1)
        with self.assertRaises(ValueError):
            classify({"results": [finding()], "errors": []}, self.reviews(), 2)

    def test_grouped_blob_schema_preserves_exact_digest(self):
        digest = self.policy["reviewed_blobs"][PATH]
        self.assertEqual(digest.replace(":", ""), git_blob(self.root / PATH))
        for invalid in (digest.replace(":", ""), digest[:-1], digest.upper(), digest + ":00000000", [digest]):
            with self.subTest(invalid=invalid):
                self.policy["reviewed_blobs"][PATH] = invalid
                with self.assertRaises(ValueError):
                    self.reviews()
        self.policy["reviewed_blobs"][PATH] = digest[:-1] + ("0" if digest[-1] != "0" else "1")
        self.assertEqual(self.reviews(), {})

    def test_repository_policy_contains_only_grouped_public_hashes(self):
        policy = json.loads(POLICY.read_text(encoding="utf-8"))
        for digest in policy["reviewed_blobs"].values():
            self.assertRegex(digest, r"^[0-9a-f]{8}(?::[0-9a-f]{8}){4}$")

    def incompatible_notice(self):
        return {
            "code": 3,
            "level": "info",
            "type": [
                "IncompatibleRule",
                {"rule_id": "example.rule", "this_version": "1.187.0", "min_version": "1.188.0"},
            ],
            "message": "PRIVATE_SCANNER_MESSAGE",
        }

    def test_informational_compatibility_notice_does_not_block_review(self):
        errors = [self.incompatible_notice(), self.incompatible_notice()]
        output = io.StringIO()
        with contextlib.redirect_stderr(output):
            self.assertEqual(
                classify({"results": [finding()], "errors": errors}, self.reviews(), 1),
                ([(KEY, "Escaped output")], []),
            )
            self.assertEqual(classify({"results": [], "errors": errors}, self.reviews(), 0), ([], []))
        self.assertIn("IncompatibleRule", output.getvalue())
        self.assertNotIn("PRIVATE_SCANNER_MESSAGE", output.getvalue())

    def test_info_notice_does_not_override_real_scanner_failure(self):
        report = {"results": [finding()], "errors": [self.incompatible_notice()]}
        with self.assertRaises(ValueError):
            classify(report, self.reviews(), 2)

    def test_warnings_and_unknown_diagnostics_are_blocking(self):
        for level, kind in (
            ("warn", ["PartialParsing", []]),
            ("warn", "Timeout"),
            ("error", "Fatal error"),
            ("info", "unknown"),
            ("info", "SemgrepWarning"),
            ("info", ["IncompatibleRule", {}]),
            ("warn", self.incompatible_notice()["type"]),
            ("error", self.incompatible_notice()["type"]),
        ):
            with self.subTest(level=level, kind=kind):
                error = {"code": 3, "level": level, "type": kind}
                self.assertFalse(diagnostic(error)[1])
                with self.assertRaises(ValueError):
                    classify({"results": [finding()], "errors": [self.incompatible_notice(), error]}, self.reviews(), 1)

    def test_malformed_diagnostics_never_pass_or_echo_raw_text(self):
        for error in (None, {}, {"code": "PRIVATE", "level": "PRIVATE", "type": "PRIVATE"}):
            with self.subTest(error=error):
                description, allowed = diagnostic(error)
                self.assertFalse(allowed)
                self.assertNotIn("PRIVATE", description)

    def test_clean_scan_passes_and_inconsistent_scan_fails(self):
        self.assertEqual(classify({"results": [], "errors": []}, self.reviews(), 0), ([], []))
        for report, status in (({"results": [], "errors": []}, 1), ({"results": [finding()], "errors": []}, 0)):
            with self.assertRaises(ValueError):
                classify(report, self.reviews(), status)

    def test_internal_matching_error_reports_structured_metadata(self):
        error = {
            "code": 2,
            "level": "warn",
            "type": "Internal matching error",
            "rule_id": RULE,
            "path": PATH,
            "spans": [{"file": PATH, "start": {"line": 10}, "source_hash": "PRIVATE_SOURCE"}],
            "message": "PRIVATE_MESSAGE",
            "long_msg": "PRIVATE_LONG_MESSAGE",
            "short_msg": "PRIVATE_SHORT_MESSAGE",
            "help": "PRIVATE_HELP",
        }
        description, allowed = diagnostic(error)
        self.assertFalse(allowed)
        self.assertIn(f"rule={RULE}", description)
        self.assertIn(f"path={PATH}", description)
        self.assertIn(f"span={PATH}:10", description)
        self.assertNotIn("PRIVATE_", description)

    def test_incompatible_rule_id_is_reported_from_tagged_payload(self):
        description, allowed = diagnostic(self.incompatible_notice())
        self.assertTrue(allowed)
        self.assertIn("rule=example.rule", description)

    def test_missing_or_unsafe_diagnostic_metadata_is_not_logged(self):
        for value in (None, [], {}, "../PRIVATE_PATH", "/PRIVATE_PATH", "PRIVATE\n::error::INJECT", "x" * 513):
            with self.subTest(value=value):
                error = {
                    "code": 2,
                    "level": "warn",
                    "type": "Internal matching error",
                    "rule_id": value,
                    "path": value,
                    "spans": [None, {"file": value, "start": {"line": "PRIVATE_LINE"}}],
                }
                description, allowed = diagnostic(error)
                self.assertFalse(allowed)
                self.assertIn("rule/path unavailable", description)
                self.assertNotIn("PRIVATE", description)
                self.assertNotIn("::error::", description)

    def test_span_line_and_list_are_bounded(self):
        error = {
            "code": 2,
            "level": "warn",
            "type": "Internal matching error",
            "spans": [
                {"file": PATH, "start": {"line": True}},
                {"file": PATH, "start": {"line": 2**40}},
                {"file": PATH, "start": {"line": 0}},
                *[{"file": PATH, "start": {"line": 42}} for _ in range(8)],
            ],
        }
        description, allowed = diagnostic(error)
        self.assertFalse(allowed)
        self.assertEqual(description.count("span="), 10)
        self.assertIn("additional spans=1", description)
        self.assertNotIn(":True", description)
        self.assertNotIn(str(2**40), description)
        self.assertNotIn(f"{PATH}:0", description)

    def test_findings_are_reported_even_when_scanner_fails(self):
        error = {"code": 2, "level": "warn", "type": "Internal matching error", "rule_id": RULE, "path": PATH}
        for status, errors in ((1, [error]), (2, []), (2, [error])):
            with self.subTest(status=status, errors=errors):
                output = io.StringIO()
                report = {"results": [finding(), finding(line=11)], "errors": errors}
                with contextlib.redirect_stderr(output), self.assertRaises(ValueError):
                    classify(report, self.reviews(), status)
                self.assertIn(f"REVIEWED FALSE POSITIVE: {PATH}:10", output.getvalue())
                self.assertIn(f"BLOCKING: {PATH}:11", output.getvalue())
                self.assertIn("1 reviewed, 1 blocking, 0 malformed", output.getvalue())
                self.assertIn(f"scanner exit status: {status}", output.getvalue())

    def test_malformed_findings_do_not_hide_other_findings_or_echo_raw_values(self):
        results = [
            finding(path="src/PRIVATE\n::error::INJECT"),
            None,
            finding(rule="PRIVATE rule"),
            finding(line=True),
            finding(line=11),
            finding(),
        ]
        output = io.StringIO()
        with contextlib.redirect_stderr(output), self.assertRaises(ValueError):
            classify({"results": results, "errors": []}, self.reviews(), 1)
        self.assertIn("1 reviewed, 1 blocking, 4 malformed", output.getvalue())
        self.assertNotIn("PRIVATE", output.getvalue())
        self.assertNotIn("::error::", output.getvalue())

    def test_cli_preserves_exit_codes_and_redacts_scanner_messages(self):
        script = Path(__file__).with_name("ci_semgrep.py")
        report_path = self.root / "report.json"
        error = {"code": 2, "level": "warn", "type": "Internal matching error", "message": "PRIVATE_MESSAGE"}
        for results, errors, status, expected in (
            ([], [], 0, 0),
            ([finding(rule="new.rule")], [], 1, 1),
            ([finding(rule="new.rule")], [error], 1, 2),
            ([], [], 2, 2),
        ):
            with self.subTest(status=status, errors=errors):
                report_path.write_text(json.dumps({"results": results, "errors": errors}), encoding="utf-8")
                proc = subprocess.run(
                    [sys.executable, str(script), str(report_path), str(status)],
                    capture_output=True,
                    text=True,
                    check=False,
                )
                self.assertEqual(proc.returncode, expected, proc.stderr)
                self.assertNotIn("PRIVATE_MESSAGE", proc.stderr)
                self.assertIn("Semgrep findings:", proc.stderr)
        report_path.write_text("PRIVATE_INVALID_JSON", encoding="utf-8")
        proc = subprocess.run(
            [sys.executable, str(script), str(report_path), "2"],
            capture_output=True,
            text=True,
            check=False,
        )
        self.assertEqual(proc.returncode, 2)
        self.assertNotIn("PRIVATE_INVALID_JSON", proc.stderr)
        self.assertIn("missing or invalid scanner JSON", proc.stderr)
        self.assertIn("scanner exit status: 2", proc.stderr)


if __name__ == "__main__":
    unittest.main()
