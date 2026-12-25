<?php
/**
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

use MediaWiki\Logging\ManualLogEntry;
use MediaWiki\MediaWikiServices;
use MediaWiki\User\User;

class EditorPromotion {
	public const GLOBAL_GROUPS = [ 'global-sysop', 'steward', 'global-rollbacker' ];
	public const API = 'https://en.wikipedia.org/w/api.php';
	private const LOCAL_GROUPS = [ 'sysop', 'bureaucrat', 'editor', 'bot' ];

	public static function onLocalUserCreated( User $user, bool $autocreated ): void {
		if ( !$autocreated || $user->isTemp() ) {
			return;
		}
		$services = MediaWikiServices::getInstance();
		$name = $services->getConnectionProvider()->getPrimaryDatabase()->newSelectQueryBuilder()
			->select( 'wsoauth_remote_name' )->from( 'wsoauth_multiauth_mappings' )
			->where( [ 'wsoauth_user' => $user->getId(), 'wsoauth_provider_id' => 'wikimedia' ] )
			->caller( __METHOD__ )->fetchField();
		if ( !is_string( $name ) || $name === '' ) {
			return;
		}
		$url = wfAppendQuery( self::API, [
			'action' => 'query', 'meta' => 'globaluserinfo', 'guiuser' => $name,
			'guiprop' => 'groups', 'format' => 'json', 'formatversion' => 2,
		] );
		try {
			$text = $services->getHttpRequestFactory()->get( $url, [
				'userAgent' => 'swmtwiki autopromote (https://swmtwiki.toolforge.org)', 'timeout' => 3,
			], __METHOD__ );
			$info = json_decode( (string)$text, true )['query']['globaluserinfo'] ?? null;
		} catch ( Exception $e ) {
			return;
		}
		if ( ( $info['name'] ?? null ) !== $name || isset( $info['locked'] ) ) {
			return;
		}
		$groups = $info['groups'] ?? [];
		if ( is_array( $groups ) && array_intersect( self::GLOBAL_GROUPS, $groups ) ) {
			self::promote( $user, $groups );
		}
	}

	public static function promote( User $user, array $groups ): ?string {
		$groupManager = MediaWikiServices::getInstance()->getUserGroupManager();
		$old = $groupManager->getUserGroups( $user );
		if ( array_intersect( self::LOCAL_GROUPS, $old ) ) {
			return null;
		}
		$groupManager->addUserToGroup( $user, 'editor' );
		$why = implode( ', ', array_intersect( self::GLOBAL_GROUPS, $groups ) );
		$entry = new ManualLogEntry( 'rights', 'rights' );
		$entry->setPerformer( User::newSystemUser( User::MAINTENANCE_SCRIPT_USER, [ 'steal' => true ] ) );
		$entry->setTarget( $user->getUserPage() );
		$entry->setComment( "global groups: $why" );
		$entry->setParameters( [ '4::oldgroups' => $old, '5::newgroups' => array_merge( $old, [ 'editor' ] ) ] );
		$entry->publish( $entry->insert() );
		return $why;
	}
}
