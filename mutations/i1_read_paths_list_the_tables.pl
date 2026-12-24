# domains::installed(): the read paths read the list of every table of the database.
s~return \(bool\)get_config\('local_dictionaries', 'version'\);~return self::tables_available();~s;
