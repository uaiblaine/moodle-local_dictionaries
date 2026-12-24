# rekey_items(): the upgrade rewrites keys without the items lock.
s~return \$this->with_items_lock\(fn\(\): int => \$this->rewrite_keys\(\), self::LOCK_WAIT_UPGRADE\);~return \$this->rewrite_keys();~s;
