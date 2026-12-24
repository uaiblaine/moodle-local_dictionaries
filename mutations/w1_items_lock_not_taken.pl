# with_items_lock(): writers of items are not serialised.
s~(private function with_items_lock\(.*?\) \{\n)~$1        return \$write();\n~s;
