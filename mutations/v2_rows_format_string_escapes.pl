# domain_rows: format_string runs with its default escaping, so the double stash escapes '&' twice.
s~plaintext::format\(\(string\)\$domain->name, \$context\)~format_string((string)\$domain->name, true, ['context' => \$context])~s;
