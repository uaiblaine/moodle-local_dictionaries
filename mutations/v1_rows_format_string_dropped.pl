# domain_rows: the name leaves raw, so multilang spans are never resolved.
s~plaintext::format\(\(string\)\$domain->name, \$context\)~(string)\$domain->name~s;
