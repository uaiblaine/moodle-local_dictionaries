# domains::read(): any database error reads as a missing table.
s~(catch \(\\dml_exception \$e\) \{\n\s*)if \(self::tables_available\(\)\) \{~$1if (false) {~s;
