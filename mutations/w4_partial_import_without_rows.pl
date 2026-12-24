# write_chunks(): a failure with no row saved is reported as a partial import.
s~if \(\$totals\['inserted'\] \+ \$totals\['updated'\] === 0\) \{~if (false) {~s;
