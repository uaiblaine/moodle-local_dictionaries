# write_chunks(): a later chunk that fails is thrown without what was saved.
s~throw new partial_import_exception\(\$e, \$totals\);~throw \$e;~s;
