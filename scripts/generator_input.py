"""Leave the published spec intact while generating the lookup types for 4.x.

The API stopped returning six properties before removing them from the spec.
An older client's cached answer can still contain them, so they must also be
absent from the generated types the reader uses for validation.
"""

import json
import sys

import yaml


spec = yaml.safe_load(sys.stdin)
for model, alias in (
    ("LookupResponse", "hosted_domains"),
    ("AsnLookupResponse", "hosted_domains"),
    ("DomainLookupResponse", "cohosted_domains"),
):
    schema = spec["components"]["schemas"][model]
    for member in (alias, "cap_reached"):
        if member not in schema["properties"]:
            continue
        if member in schema.get("required", []) or schema["properties"][member].get("deprecated") is not True:
            sys.exit(f"{model}.{member} is no longer an optional deprecated field")
        del schema["properties"][member]

json.dump(spec, sys.stdout)
