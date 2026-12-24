<?php
/**
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

use MediaWiki\Logger\LoggerFactory;
use MediaWiki\MediaWikiServices;
use WikimediaAccounts\Accounts;
use WikimediaAccounts\GlobalAccounts;

return [
	'WikimediaAccounts' => static function ( MediaWikiServices $services ): Accounts {
		$config = $services->getMainConfig();
		return new Accounts(
			new GlobalAccounts( $services->getHttpRequestFactory(), $config->get( 'WikimediaAccountsApi' ) ),
			$services->getConnectionProvider(),
			$services->getUserFactory(),
			$services->getUserGroupManager(),
			$services->getPermissionManager(),
			$services->getRenameUserFactory(),
			$services->getDatabaseBlockStore(),
			$services->getMovePageFactory(),
			$services->getDeletePageFactory(),
			$services->getUndeletePageFactory(),
			$services->getWikiPageFactory(),
			$services->getMainWANObjectCache(),
			LoggerFactory::getInstance( 'WikimediaAccounts' ),
			$config->get( 'WikimediaAccountsProvider' )
		);
	},
];
