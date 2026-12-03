"""Review policy must not hide new findings or scanner failures."""

import contextlib
import io
import json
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


if __name__ == "__main__":
    unittest.main()
