<?php
/**
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace WikimediaAccounts;

use MediaWiki\Http\HttpRequestFactory;
use RuntimeException;

/**
 * What Wikimedia knows about its accounts.
 */
class GlobalAccounts {
	public function __construct(
		private readonly HttpRequestFactory $http,
		private readonly string $api
	) {
	}

	/** @return array|null id, name and registration, null when there is no such account */
	public function byName( string $name ): ?array {
		return $this->account( [ 'guiuser' => $name ] );
	}

	public function byId( int $id ): ?array {
		return $this->account( [ 'guiid' => $id ] );
	}

	/**
	 * Names that this account had before, newest first, with the time when each one ended.
	 *
	 * @return array[]
	 */
	public function oldNames( string $name ): array {
		$found = [];
		$before = [];
		while ( count( $found ) < 10 ) {
			$data = $this->query( $before + [
				'list' => 'logevents', 'leaction' => 'gblrename/rename', 'letitle' => "Special:CentralAuth/$name",
				'leprop' => 'details|timestamp', 'lelimit' => 1,
			] );
			$event = $data['query']['logevents'][0] ?? null;
			if ( !isset( $event['params']['olduser'] ) ) {
				break;
			}
			$name = $event['params']['olduser'];
			$found[] = [ 'name' => $name, 'time' => wfTimestamp( TS_MW, $event['timestamp'] ) ];
			$before = [ 'lestart' => $event['timestamp'] ];
		}
		return $found;
	}

	/** @return array[] old and new name of everyone who was renamed in the last days, oldest first */
	public function recentRenames( int $days ): array {
		$found = [];
		$continue = [];
		do {
			$data = $this->query( $continue + [
				'list' => 'logevents', 'leaction' => 'gblrename/rename', 'leprop' => 'details|timestamp', 'lelimit' => 'max',
				'ledir' => 'newer', 'lestart' => wfTimestamp( TS_ISO_8601, time() - $days * 86400 ),
			] );
			foreach ( $data['query']['logevents'] ?? [] as $event ) {
				if ( isset( $event['params']['olduser'] ) ) {
					$found[] = [ 'old' => $event['params']['olduser'], 'new' => $event['params']['newuser'] ];
				}
			}
			$continue = $data['continue'] ?? [];
		} while ( $continue );
		return $found;
	}

	private function account( array $who ): ?array {
		$data = $this->query( $who + [ 'meta' => 'globaluserinfo' ] );
		$account = $data['query']['globaluserinfo'] ?? null;
		if ( !$account && !isset( $data['error'] ) ) {
			throw new RuntimeException( 'no answer about ' . reset( $who ) );
		}
		return isset( $account['id'] ) ? [
			'id' => (int)$account['id'], 'name' => $account['name'], 'registration' => wfTimestamp( TS_MW, $account['registration'] ),
		] : null;
	}

	private function query( array $params ): array {
		$url = wfAppendQuery( $this->api, $params + [ 'action' => 'query', 'format' => 'json', 'formatversion' => 2 ] );
		$text = $this->http->get( $url, [ 'userAgent' => 'swmtwiki accounts (https://swmtwiki.toolforge.org)', 'timeout' => 15 ], __METHOD__ );
		$data = json_decode( (string)$text, true );
		if ( !is_array( $data ) ) {
			throw new RuntimeException( 'no answer from the API' );
		}
		// an unknown id is an error for the API, an unknown name is not
		$error = $data['error']['code'] ?? null;
		if ( $error !== null && $error !== 'invaliduserid' ) {
			throw new RuntimeException( "error from the API: $error" );
		}
		return $data;
	}
}
