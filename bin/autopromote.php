<?php
/**
 * Makes global sysops, stewards and global rollbackers editors of this wiki.
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

use MediaWiki\Json\FormatJson;
use MediaWiki\Maintenance\Maintenance;

class Autopromote extends Maintenance {
	public function execute() {
		$services = $this->getServiceContainer();
		foreach ( $this->getGlobalUsers() as $name => $groups ) {
			$user = $services->getUserFactory()->newFromName( $name );
			if ( !$user || !$user->isRegistered() ) {
				continue;
			}
			$why = EditorPromotion::promote( $user, $groups );
			if ( $why !== null ) {
				$this->output( "$name is an editor now ($why)\n" );
			}
		}
	}

	private function getGlobalUsers(): array {
		$users = [];
		$continue = [];
		do {
			$url = wfAppendQuery( EditorPromotion::API, $continue + [
				'action' => 'query', 'list' => 'globalallusers', 'agugroup' => implode( '|', EditorPromotion::GLOBAL_GROUPS ),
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
}

return Autopromote::class;
