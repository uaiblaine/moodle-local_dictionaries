# resolver: missing labels are stored with one cache call each.
s~\$cache->set_many\(\$entries\);~foreach (\$entries as \$key => \$value) { \$cache->set(\$key, \$value); }~s;
