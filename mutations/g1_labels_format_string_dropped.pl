# get_reference_labels: labels leave the service raw.
s~plaintext::from_formatted\(util::format_string\(\(string\)\$label, \$context, true, \['escape' => false\]\)\)~(string)\$label~s;
