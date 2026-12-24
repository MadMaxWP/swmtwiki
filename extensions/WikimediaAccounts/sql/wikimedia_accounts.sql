-- which wikimedia account a user is, by the number that stays the same after a rename
CREATE TABLE /*_*/wikimedia_accounts (
	wa_user INT UNSIGNED NOT NULL PRIMARY KEY,
	wa_global BIGINT UNSIGNED NOT NULL
) /*$wgDBTableOptions*/;

CREATE UNIQUE INDEX /*i*/wa_global ON /*_*/wikimedia_accounts (wa_global);
