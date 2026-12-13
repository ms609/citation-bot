"""Check the Git index for portable paths and NFC UTF-8 text. Run after git add."""

import codecs
import io
import subprocess
import sys
import unicodedata
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
# Only skip known binary assets. A NUL in a source file must not hide invalid text.
BINARY_ASSETS = {"src/assets/CiteBot.png", "src/assets/spinner_18_18.gif"}


def path_errors(paths):
    """Compare full paths and every directory prefix, even on a case-insensitive host."""
    seen = {}
    for path in paths:
        if any(char.isspace() for char in path):
            yield f"{ascii(path)}: whitespace is not allowed in repository paths"
        elif not path.isascii() or not path.isprintable():
            yield f"{ascii(path)}: expected printable ASCII in repository paths"
        parts = path.split("/")
        for i in range(1, len(parts) + 1):
            prefix = "/".join(parts[:i])
            kind = "file" if i == len(parts) else "directory"
            previous, previous_kind = seen.setdefault(prefix.casefold(), (prefix, kind))
            if (previous, previous_kind) != (prefix, kind):
                yield f"case-insensitive collision: {previous_kind} {ascii(previous)} and {kind} {ascii(prefix)}"
                break


def text_errors(path, data):
    if data.startswith(codecs.BOM_UTF8):
        yield f"{path}:1: unexpected UTF-8 BOM (U+FEFF)"
    try:
        text = data.decode("utf-8")
    except UnicodeDecodeError as error:
        line = data.count(b"\n", 0, error.start) + 1
        yield f"{path}:{line}: invalid UTF-8 at byte {error.start} (0x{data[error.start]:02X})"
        return
    if "\0" in text:
        line = text.count("\n", 0, text.index("\0")) + 1
        yield f"{path}:{line}: unexpected NUL (U+0000)"
    if not unicodedata.is_normalized("NFC", text):
        for number, line in enumerate(text.split("\n"), 1):
            normalized = unicodedata.normalize("NFC", line)
            if line != normalized:
                pos = next(i for i, (a, b) in enumerate(zip(line, normalized)) if a != b)
                codes = " ".join(f"U+{ord(c):04X}" for c in line[pos : pos + 3])
                yield f"{path}:{number}:{pos + 1}: non-NFC text starting at {codes}, expected U+{ord(normalized[pos]):04X}"
    # Format controls such as LEFT-TO-RIGHT MARK survive NFC and silently change path globs.
    if path.startswith(".github/workflows/") and path.endswith((".yml", ".yaml")):
        for number, line in enumerate(text.split("\n"), 1):
            for col, char in enumerate(line, 1):
                if unicodedata.category(char) == "Cf":
                    yield f"{path}:{number}:{col}: workflow contains U+{ord(char):04X} {unicodedata.name(char, '')}"


def check_repository(root):
    # NUL framing preserves unusual filenames. Read staged blobs, never symlink targets.
    entries = subprocess.check_output(["git", "ls-files", "--stage", "-z"], cwd=root)
    blobs = {}
    for entry in entries.split(b"\0"):
        if not entry:
            continue
        metadata, raw_path = entry.split(b"\t", 1)
        mode, oid, stage = metadata.split()
        path = raw_path.decode("utf-8", "surrogateescape")
        if stage != b"0":
            raise ValueError(f"Unmerged index entry {ascii(path)}")
        blobs[path] = None if mode == b"160000" else oid

    yield from path_errors(blobs)
    files = {p: oid for p, oid in blobs.items() if oid and p not in BINARY_ASSETS}
    batch = b"".join(oid + b"\n" for oid in files.values())
    output = io.BytesIO(subprocess.check_output(["git", "cat-file", "--batch"], cwd=root, input=batch))
    for path, oid in files.items():
        actual, kind, size = output.readline().split()
        data = output.read(int(size))
        if actual != oid or kind != b"blob" or output.read(1) != b"\n":
            raise ValueError(f"Invalid Git blob for {ascii(path)}")
        yield from text_errors(path if path.isascii() and path.isprintable() else ascii(path), data)


def main():
    errors = list(check_repository(ROOT))
    for message in errors:
        print(f"Repository check: {message}", file=sys.stderr)
    if errors:
        return 1
    print("Tracked paths and UTF-8 NFC text passed.")
    return 0


if __name__ == "__main__":
    sys.exit(main())
