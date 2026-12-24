# domains::read(): a missing table takes the page of a consumer down.
s~(catch \(\\dml_exception \$e\) \{\n\s*)if \(self::tables_available\(\)\) \{~$1if (true) {~s;
