"""Opens the generated models' response enums, so a value the API adds reads as served.

php-nextgen refuses a value outside the pinned spec while it deserializes: an inline enum
(`tier`, `license_type`, `outcome`, `verdict`, an ISP proxy's `confidence`,
a proxy's `match`) in its setter, and again in
`listInvalidProperties()`, which the transport walks after reading an answer, and a
referenced one (`standing`, a format) because it is a native enum, which cannot hold another
value. Each fails the whole call. This drops both checks for each inline enum and types the
referenced members as strings, in the response models alone: `Model/DatabaseFormat` stays an
enum, and the request side refuses a format outside it before the network. It fails the
generation when a model changed shape, or when one still holds a closed enum after that, such as
one a re-pin added that neither table below names.

    python3 scripts/open_enums.py src/Internal/Model
"""

import pathlib
import re
import sys

model = sys.argv[1]

# The members typed as a native enum in an answer, by file.
TYPED = {
    "Database.php": ["Standing"],
    "DatabaseVersion.php": ["DatabaseFormat"],
    "ChecksumsResponse.php": ["DatabaseFormat"],
}
# The inline enums whose setter and listInvalidProperties() refuse a value outside the
# pinned spec, by file.
OPEN = {
    "Database.php": 1,
    "Download.php": 1,
    "EntitlementPlan.php": 1,
    "IspproxyDetail.php": 1,
    "ProxyDetail.php": 1,
    "UserAgentVerdict.php": 1,
}

SETTER = re.compile(
    r"\n {8}\$allowedValues = self::get\w+AllowableValues\(\);\n"
    r" {8}if \([^\n]*in_array\([^\n]*\)\) \{\n"
    r" {12}throw new InvalidArgumentException\(\n(?: {16}[^\n]*\n)+? {12}\);\n {8}\}"
)
LISTED = re.compile(
    r"\n {8}\$allowedValues = self::get\w+AllowableValues\(\);\n"
    r" {8}if \([^\n]*in_array\([^\n]*\)\) \{\n"
    r" {12}\$invalidProperties\[\] = sprintf\(\n(?: {16}[^\n]*\n)+? {12}\);\n {8}\}"
)

opened = 0
for name, enums in TYPED.items():
    path = f"{model}/{name}"
    text = open(path).read()
    for enum in enums:
        full = re.escape(f"\\InternetData\\Internal\\Model\\{enum}") + r"(?![A-Za-z0-9_])"
        text, n = re.subn(full, "string", text)
        if n == 0:
            sys.exit(f"{path} no longer names {enum}: the model changed shape")
        opened += 1
    open(path, "w").write(text)
for name, want in OPEN.items():
    path = f"{model}/{name}"
    text = open(path).read()
    for check, what in ((SETTER, "setter"), (LISTED, "listInvalidProperties")):
        text, n = check.subn("", text)
        if n != want:
            sys.exit(f"{path}: {n} {what} checks found, want {want}: the model changed shape")
    open(path, "w").write(text)
    opened += want
# No model here is one a request is built from, so none may still refuse a value.
models = {path.stem: path.read_text() for path in sorted(pathlib.Path(model).glob("*.php"))}
natives = [name for name, text in models.items() if re.search(r"^enum \w+", text, re.M)]
for name, text in models.items():
    if name in natives:
        continue
    typed = [e for e in natives if re.search(rf"\\Model\\{e}(?![A-Za-z0-9_])", text)]
    if typed or "AllowableValues();\n        if (" in text:
        sys.exit(f"{model}/{name}.php holds a closed enum: add it to TYPED or OPEN")
print(f"  {opened} response enum(s) opened")
