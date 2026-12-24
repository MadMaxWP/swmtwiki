<?php
/**
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace WikimediaAccounts;

class LoginHook {
	public function __construct( private readonly Accounts $accounts ) {
	}

	/**
	 * Wikimedia has said who it is, WSOAuth has not looked for the local account yet.
	 *
	 * @param array|false &$info
	 * @param string|null &$error
	 * @param string $provider
	 * @return bool
	 */
	public function onWSOAuthAfterGetUser( &$info, &$error, $provider ) {
		if ( !$info || !isset( $info['name'] ) ) {
			return true;
		}
		$error = $this->accounts->login( ucfirst( $info['name'] ), $provider );
		return $error === null;
	}

	/** @param \MediaWiki\User\User $user */
	public function onUserLoadAfterLoadFromSession( $user ) {
		if ( $user->isRegistered() ) {
			$this->accounts->refresh( $user );
		}
	}
}
