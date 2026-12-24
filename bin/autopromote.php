<?php
/**
 * Makes global sysops, stewards and global rollbackers editors of this wiki.
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

use MediaWiki\Json\FormatJson;
use MediaWiki\Logging\ManualLogEntry;
use MediaWiki\Maintenance\Maintenance;
use MediaWiki\User\User;

class Autopromote extends Maintenance {
	private const GLOBAL_GROUPS = [ 'global-sysop', 'steward', 'global-rollbacker' ];
	// users in one of these are left alone
	private const LOCAL_GROUPS = [ 'sysop', 'bureaucrat', 'editor', 'bot' ];
	private const API = 'https://en.wikipedia.org/w/api.php';

	public function execute() {
		$services = $this->getServiceContainer();
		$groupManager = $services->getUserGroupManager();
		foreach ( $this->getGlobalUsers() as $name => $groups ) {
			$user = $services->getUserFactory()->newFromName( $name );
			if ( !$user || !$user->isRegistered() ) {
				continue;
			}
			$old = $groupManager->getUserGroups( $user );
			if ( array_intersect( self::LOCAL_GROUPS, $old ) ) {
				continue;
			}
			$groupManager->addUserToGroup( $user, 'editor' );
			$why = implode( ', ', array_intersect( self::GLOBAL_GROUPS, $groups ) );
			$this->log( $user, $old, $why );
			$this->output( "$name is an editor now ($why)\n" );
		}
	}

	private function getGlobalUsers(): array {
		$users = [];
		$continue = [];
		do {
			$url = wfAppendQuery( self::API, $continue + [
				'action' => 'query', 'list' => 'globalallusers', 'agugroup' => implode( '|', self::GLOBAL_GROUPS ),
				'aguprop' => 'groups|lockinfo', 'agulimit' => 'max', 'format' => 'json', 'formatversion' => 2,
			] );
			$text = $this->getServiceContainer()->getHttpRequestFactory()->get( $url, [
				'userAgent' => 'swmtwiki autopromote (https://swmtwiki.toolforge.org)', 'timeout' => 30,
			], __METHOD__ );
			$data = FormatJson::decode( (string)$text, true );
			if ( !isset( $data['query']['globalallusers'] ) ) {
				$this->fatalError( 'no answer from the API: ' . substr( (string)$text, 0, 300 ) );
			}
			foreach ( $data['query']['globalallusers'] as $user ) {
				if ( !isset( $user['locked'] ) ) {
					$users[$user['name']] = $user['groups'];
				}
			}
			$continue = $data['continue'] ?? [];
		} while ( $continue );
		return $users;
	}

	private function log( User $user, array $old, string $why ): void {
		$entry = new ManualLogEntry( 'rights', 'rights' );
		$entry->setPerformer( User::newSystemUser( User::MAINTENANCE_SCRIPT_USER, [ 'steal' => true ] ) );
		$entry->setTarget( $user->getUserPage() );
		$entry->setComment( "global groups: $why" );
		$entry->setParameters( [ '4::oldgroups' => $old, '5::newgroups' => array_merge( $old, [ 'editor' ] ) ] );
		$entry->publish( $entry->insert() );
	}
}

return Autopromote::class;
