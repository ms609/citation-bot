"""Exercise safe XML parsing and redacted CI diagnostics without network access."""

import subprocess
import sys
import tempfile
import unittest
from pathlib import Path

from ci_test_report import coverage_metrics, read_cases, write_report


class TestReportTests(unittest.TestCase):
    def setUp(self):
        folder = tempfile.TemporaryDirectory()
        self.addCleanup(folder.cleanup)
        self.root = Path(folder.name)
        self.junit = self.root / "junit.xml"
        self.coverage = self.root / "coverage.xml"
        self.debug = self.root / "DebugLog.txt"

    def test_normal_junit_and_redacted_artifacts(self):
        self.junit.write_text(
            '<testsuites><testsuite><testcase classname="ExampleTest" name="test_ok" time="0.25"/>'
            '<testcase class="ExampleTest" name="test_fail with data set #0" time="0.5">'
            "<failure>PRIVATE_ASSERTION</failure><system-out>PRIVATE_OUTPUT</system-out></testcase>"
            '<testcase classname="ExampleTest" name="test_error"><error>PRIVATE_ERROR</error></testcase>'
            '<testcase classname="ExampleTest" name="test_skip"><skipped/></testcase>'
            "</testsuite></testsuites>",
            encoding="utf-8",
        )
        cases, warning = read_cases(self.junit)
        self.assertEqual(warning, "")
        self.assertEqual(
            cases,
            [
                ("ExampleTest", "test_ok", 0.25, "passed"),
                ("ExampleTest", "test_fail", 0.5, "failure"),
                ("ExampleTest", "test_error", 0.0, "error"),
                ("ExampleTest", "test_skip", 0.0, "skipped"),
            ],
        )
        self.debug.write_text("PRIVATE_DEBUG", encoding="utf-8")
        output = self.root / "diagnostics"
        write_report(self.junit, self.coverage, self.debug, output, "8.4")
        self.assertEqual(read_cases(output / "junit.xml"), (cases, ""))
        for artifact in output.iterdir():
            self.assertNotIn("PRIVATE_", artifact.read_text(encoding="utf-8"))

    def test_junit_rejects_dtds_in_multiple_encodings(self):
        for encoding in ("utf-8", "utf-16", "utf-16-be"):
            for dtd in ("<!DOCTYPE testsuites>", '<!DOCTYPE testsuites [<!ENTITY x "PRIVATE_ENTITY">]>'):
                with self.subTest(encoding=encoding, dtd=dtd):
                    self.junit.write_text(
                        dtd + '<testsuites><testcase name="test_ok"/></testsuites>', encoding=encoding
                    )
                    self.assertEqual(read_cases(self.junit), ([], "JUnit report could not be parsed."))

    def test_external_dtds_are_rejected_without_exposing_details(self):
        for root, source, reader in (
            ("testsuites", self.junit, read_cases),
            ("coverage", self.coverage, coverage_metrics),
        ):
            with self.subTest(root=root):
                source.write_text(f'<!DOCTYPE {root} SYSTEM "file:///PRIVATE_PATH"><{root}/>', encoding="utf-8")
                result = str(reader(source))
                self.assertIn("could not be parsed", result)
                self.assertNotIn("PRIVATE_PATH", result)

    def test_junit_accepts_utf16_and_predefined_entities(self):
        self.junit.write_text(
            '<testsuites><testcase classname="ExampleTest" name="test_ok"><system-out>&amp;</system-out>'
            "</testcase></testsuites>",
            encoding="utf-16",
        )
        self.assertEqual(read_cases(self.junit), ([("ExampleTest", "test_ok", 0.0, "passed")], ""))

    def test_coverage_metrics_normal(self):
        for encoding in ("utf-8", "utf-16"):
            with self.subTest(encoding=encoding):
                self.coverage.write_text(
                    '<coverage><project><metrics files="1" statements="4" coveredstatements="3" '
                    'methods="2" coveredmethods="1" elements="6" coveredelements="4"/>'
                    "</project></coverage>",
                    encoding=encoding,
                )
                self.assertEqual(
                    coverage_metrics(self.coverage)[1:],
                    ["statements: 3/4 (75.0%).", "methods: 1/2 (50.0%).", "elements: 4/6 (66.7%)."],
                )

    def test_coverage_metrics_rejects_dtd_before_valid_metrics(self):
        for encoding in ("utf-8", "utf-16", "utf-16-be"):
            with self.subTest(encoding=encoding):
                self.coverage.write_text(
                    '<!DOCTYPE coverage [<!ENTITY x "4">]>'
                    '<coverage><project><metrics files="1" statements="&x;" coveredstatements="3"/>'
                    "</project></coverage>",
                    encoding=encoding,
                )
                self.assertEqual(coverage_metrics(self.coverage)[1:], ["Coverage metrics could not be parsed."])

    def test_missing_and_malformed_input(self):
        self.assertIn("not found", read_cases(self.junit)[1])
        self.assertEqual(coverage_metrics(self.coverage), ["Coverage XML: not produced."])
        self.junit.write_text("<testsuites>", encoding="utf-8")
        self.coverage.write_text("<coverage>", encoding="utf-8")
        self.assertEqual(read_cases(self.junit), ([], "JUnit report could not be parsed."))
        self.assertEqual(coverage_metrics(self.coverage)[1:], ["Coverage metrics could not be parsed."])

    def test_php86_cli_diagnostics(self):
        self.junit.write_text(
            '<testsuites><testcase classname="ExampleTest" name="test_ok"/></testsuites>',
            encoding="utf-8",
        )
        output = self.root / "diagnostics"
        subprocess.run(
            [
                sys.executable,
                str(Path(__file__).with_name("ci_test_report.py")),
                "--php-version",
                "8.6",
                "--junit",
                str(self.junit),
                "--coverage",
                str(self.coverage),
                "--debug-log",
                str(self.debug),
                "--output-dir",
                str(output),
            ],
            check=True,
        )
        self.assertIn('name="PHP 8.6"', (output / "junit.xml").read_text(encoding="utf-8"))

    def test_rejected_junit_produces_only_safe_diagnostics(self):
        self.junit.write_text(
            '<!DOCTYPE testsuites [<!ENTITY x "PRIVATE_ENTITY">]><testsuites>&x;</testsuites>', encoding="utf-8"
        )
        output = self.root / "diagnostics"
        write_report(self.junit, self.coverage, self.debug, output, "8.6")
        self.assertFalse((output / "junit.xml").exists())
        self.assertIn("JUnit report could not be parsed.", (output / "summary.md").read_text(encoding="utf-8"))
        self.assertEqual((output / "timings.txt").read_text(encoding="utf-8"), "")
        self.assertNotIn("PRIVATE_ENTITY", (output / "summary.md").read_text(encoding="utf-8"))


if __name__ == "__main__":
    unittest.main()
