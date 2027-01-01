"""Leave the published spec intact while generating the lookup types for 4.x.

The API stopped returning six properties before removing them from the spec.
An older client's cached answer can still contain them, so they must also be
absent from the generated types the reader uses for validation.
"""

import sys


def block(lines, header, span):
    """Match one key in the pinned spec's layout, including everything indented under it."""
    start, stop = span
    matches = [i for i in range(start, stop) if lines[i] == header + "\n"]
    if len(matches) != 1:
        sys.exit(f"expected exactly one {header.strip()} in the pinned spec, found {len(matches)}")
    first = matches[0]
    deeper = " " * (len(header) - len(header.lstrip()) + 1)
    end = first + 1
    while end < stop and (lines[end].isspace() or lines[end].startswith(deeper)):
        end += 1
    return first, end


# Use the pin's exact indentation and stop for review if its layout changes.
# Only the selected blocks are removed. Everything else stays byte for byte.
lines = sys.stdin.readlines()
removed = []
for model, alias in (
    ("LookupResponse", "hosted_domains"),
    ("AsnLookupResponse", "hosted_domains"),
    ("DomainLookupResponse", "cohosted_domains"),
):
    schema = block(lines, f"    {model}:", (0, len(lines)))
    properties = block(lines, "      properties:", schema)
    start, end = block(lines, "      required:", schema)
    for member in (alias, "cap_reached"):
        first, last = block(lines, f"        {member}:", properties)
        if f"        - {member}\n" in lines[start:end] or "          deprecated: true\n" not in lines[first:last]:
            sys.exit(f"{model}.{member} is no longer an optional deprecated field")
        removed.append((first, last))

for start, end in sorted(removed, reverse=True):
    del lines[start:end]
sys.stdout.writelines(lines)
