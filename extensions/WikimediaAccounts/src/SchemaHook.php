<?php
/**
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace WikimediaAccounts;

use MediaWiki\Installer\Hook\LoadExtensionSchemaUpdatesHook;

class SchemaHook implements LoadExtensionSchemaUpdatesHook {
	public function onLoadExtensionSchemaUpdates( $updater ) {
		$updater->addExtensionTable( 'wikimedia_accounts', dirname( __DIR__ ) . '/sql/wikimedia_accounts.sql' );
	}
}
