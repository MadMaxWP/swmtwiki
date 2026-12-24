<?php
/**
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace WikimediaAccounts;

use MediaWiki\Maintenance\Maintenance;

/**
 * Renames users of this wiki who were renamed on Wikimedia.
 */
class SyncAccounts extends Maintenance {
	public function __construct() {
		parent::__construct();
		$this->requireExtension( 'WikimediaAccounts' );
	}

	public function execute() {
		$done = $this->getServiceContainer()->getService( 'WikimediaAccounts' )->sync();
		foreach ( $done as $line ) {
			$this->output( "$line\n" );
		}
		return !preg_grep( '/^failed/', $done );
	}
}

return SyncAccounts::class;
