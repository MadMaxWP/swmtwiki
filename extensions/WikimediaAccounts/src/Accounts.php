<?php
/**
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace WikimediaAccounts;

use MediaWiki\Block\DatabaseBlockStore;
use MediaWiki\CommentStore\CommentStoreComment;
use MediaWiki\Content\Content;
use MediaWiki\Content\WikitextContent;
use MediaWiki\Extension\UserMerge\MergeUser;
use MediaWiki\Extension\UserMerge\UserMergeLogger;
use MediaWiki\Page\DeletePageFactory;
use MediaWiki\Page\MovePageFactory;
use MediaWiki\Page\UndeletePageFactory;
use MediaWiki\Page\WikiPageFactory;
use MediaWiki\Permissions\PermissionManager;
use MediaWiki\RenameUser\RenameUserFactory;
use MediaWiki\Revision\SlotRecord;
use MediaWiki\Title\Title;
use MediaWiki\User\User;
use MediaWiki\User\UserFactory;
use MediaWiki\User\UserGroupManager;
use Psr\Log\LoggerInterface;
use RuntimeException;
use StatusValue;
use Throwable;
use Wikimedia\ObjectCache\WANObjectCache;
use Wikimedia\Rdbms\IConnectionProvider;
use Wikimedia\Rdbms\IDatabase;
use Wikimedia\Rdbms\IDBAccessObject;
use Wikimedia\Rdbms\IExpression;
use Wikimedia\Rdbms\LikeValue;

/**
 * The accounts of this wiki and the Wikimedia accounts that they belong to.
 */
class Accounts {
	private const MAPPING = 'wsoauth_multiauth_mappings';
	private const ADMINS = [ 'sysop', 'bureaucrat', 'interface-admin' ];

	/** @var string[] what was changed */
	private array $done = [];

	public function __construct(
		private readonly GlobalAccounts $global,
		private readonly IConnectionProvider $connections,
		private readonly UserFactory $users,
		private readonly UserGroupManager $groups,
		private readonly PermissionManager $permissions,
		private readonly RenameUserFactory $renames,
		private readonly DatabaseBlockStore $blocks,
		private readonly MovePageFactory $moves,
		private readonly DeletePageFactory $deletions,
		private readonly UndeletePageFactory $restores,
		private readonly WikiPageFactory $pages,
		private readonly WANObjectCache $cache,
		private readonly LoggerInterface $logger,
		private readonly string $provider
	) {
	}

	/** @return string|null why the user can't log in */
	public function login( string $name, string $provider ): ?string {
		if ( $provider !== $this->provider ) {
			return null;
		}
		$user = $this->local( $name );
		if ( $user && !$this->hasLogin( $user ) && array_intersect( self::ADMINS, $this->groups->getUserGroups( $user ) ) ) {
			// an admin that was made on the server is not the wikimedia account with the same name
			return "The account $name can not be used with a Wikimedia login.";
		}
		try {
			$account = $this->global->byName( $name );
			if ( $account ) {
				$this->locked( fn () => $this->claim( $name, $account ) );
			}
		} catch ( Throwable $e ) {
			$this->logger->error( "login of $name: {$e->getMessage()}", [ 'exception' => $e ] );
			// someone new could be someone who was renamed, so it's better to wait than to make a second account
			if ( !$user || !$this->hasLogin( $user ) ) {
				return 'Wikimedia did not answer. Please try again in a few minutes.';
			}
		}
		$user = $this->local( $name );
		if ( $user ) {
			$this->forget( $user );
		}
		return null;
	}

	/** The job renames users in another container, the cache of this one doesn't know that yet. */
	public function refresh( User $user ): void {
		$name = $this->connections->getReplicaDatabase()->newSelectQueryBuilder()->select( 'user_name' )->from( 'user' )
			->where( [ 'user_id' => $user->getId() ] )->caller( __METHOD__ )->fetchField();
		if ( $name !== $user->getName() ) {
			$this->forget( $user );
			$user->load( IDBAccessObject::READ_LATEST );
		}
	}

	/** @return string[] what was changed */
	public function sync(): array {
		$this->done = [];
		$db = $this->db();
		$names = $db->newSelectQueryBuilder()->select( 'user_name' )->distinct()->from( 'user' )
			->join( self::MAPPING, null, 'wsoauth_user = user_id' )->leftJoin( 'wikimedia_accounts', null, 'wa_user = user_id' )
			->where( [ 'wa_user' => null, 'wsoauth_provider_id' => $this->provider ] )->caller( __METHOD__ )->fetchFieldValues();
		foreach ( $names as $name ) {
			$this->update( $name, function () use ( $name ) {
				$user = $this->local( $name );
				$account = $user ? $this->global->byName( $name ) : null;
				// a younger account means that the user was renamed and someone registered the old name again
				return $account && $this->isOldEnough( $user, $account ) ? $account : null;
			} );
		}
		foreach ( $this->global->recentRenames( 7 ) as [ 'old' => $old, 'new' => $new ] ) {
			$user = $this->local( $old );
			if ( $user && $this->hasLogin( $user ) ) {
				$id = $this->globalId( $user );
				$this->update( $old, fn () => $id ? $this->global->byId( $id ) : $this->global->byName( $new ) );
			}
		}
		$this->mergeDuplicates();
		return $this->done;
	}

	/** Second accounts that were only set aside before. */
	private function mergeDuplicates(): void {
		$db = $this->db();
		$names = $db->newSelectQueryBuilder()->select( 'user_name' )->from( 'user' )
			->where( $db->expr( 'user_name', IExpression::LIKE, new LikeValue( $db->anyString(), ' (duplicate)' ) ) )
			->caller( __METHOD__ )->fetchFieldValues();
		foreach ( $names as $name ) {
			$user = $this->local( $name );
			$owner = $this->local( substr( $name, 0, -strlen( ' (duplicate)' ) ) );
			if ( $owner && $this->globalId( $owner ) && !$this->hasLogin( $user ) ) {
				$this->merge( $user, $owner );
			}
		}
	}

	private function update( string $name, callable $find ): void {
		try {
			$account = $find();
			if ( $account ) {
				$this->locked( fn () => $this->claim( $account['name'], $account ) );
			}
		} catch ( Throwable $e ) {
			$this->logger->error( "$name: {$e->getMessage()}", [ 'exception' => $e ] );
			$this->done[] = "failed for $name: {$e->getMessage()}";
		}
	}

	/**
	 * Makes sure that the user with this name is the one of this Wikimedia account.
	 */
	private function claim( string $name, array $account ): void {
		$owner = $this->byGlobalId( $account['id'] );
		$history = $this->global->oldNames( $name );
		$first = $this->byOldName( $history );
		if ( $first ) {
			if ( $owner ) {
				$this->merge( $owner, $first );
			}
			$this->link( $first, $account['id'] );
			$owner = $first;
		}
		$user = $this->local( $name );
		if ( $user && $owner && $user->getId() === $owner->getId() ) {
			return;
		}
		if ( $user ) {
			$other = $this->globalId( $user );
			if ( !$owner && !$other && $this->isOldEnough( $user, $account ) ) {
				$this->link( $user, $account['id'] );
				return;
			}
			// made after the account got this name, so it's the same person
			if ( $owner && !$other && $history && $user->getRegistration() > $history[0]['time'] ) {
				$this->merge( $user, $owner );
			} else {
				$this->free( $user, $other );
			}
		}
		if ( $owner ) {
			$this->rename( $owner, $name, 'renamed on Wikimedia' );
			$this->map( $owner, $name );
		}
	}

	/** The user that this account had here under an earlier name. */
	private function byOldName( array $history ): ?User {
		foreach ( $history as [ 'name' => $old, 'time' => $time ] ) {
			foreach ( [ $old, "$old (old account)" ] as $name ) {
				$user = $this->local( $name );
				// the name can be in use again, but not by someone who was here before the rename
				if ( $user && !$this->globalId( $user ) && ( $user->getRegistration() ?: '0' ) < $time && $this->hadLogin( $user ) ) {
					return $user;
				}
			}
		}
		return null;
	}

	/** Nobody can have a user here from before the account existed. */
	private function isOldEnough( User $user, array $account ): bool {
		$registered = $user->getRegistration();
		return !$registered || $account['registration'] <= $registered;
	}

	/** Moves everything of a second account to the first one and removes it. */
	private function merge( User $user, User $owner ): void {
		$name = $user->getName();
		$this->asMaintenance( function ( User $performer ) use ( $user, $owner ) {
			$this->movePages( $performer, $user, $owner );
			$merge = new MergeUser( $user, $owner, new UserMergeLogger(), $this->blocks );
			$merge->merge( $performer, __METHOD__ );
			$this->map( $user, null );
			$this->db()->newDeleteQueryBuilder()->deleteFrom( 'wikimedia_accounts' )
				->where( [ 'wa_user' => $user->getId() ] )->caller( __METHOD__ )->execute();
			$merge->delete( $performer, 'wfMessage' );
		} );
		$this->forget( $user );
		$this->forget( $owner );
		$this->logger->info( "merged $name into {$owner->getName()}" );
		$this->done[] = "merged $name into {$owner->getName()}";
	}

	/** The user pages of the second account become the ones of the first. */
	private function movePages( User $performer, User $user, User $owner ): void {
		$db = $this->db();
		$from = strtr( $user->getName(), ' ', '_' );
		$pages = $db->newSelectQueryBuilder()->select( [ 'page_namespace', 'page_title' ] )->from( 'page' )
			->where( [
				'page_namespace' => [ NS_USER, NS_USER_TALK ],
				$db->expr( 'page_title', '=', $from )
					->or( 'page_title', IExpression::LIKE, new LikeValue( "$from/", $db->anyString() ) ),
			] )->caller( __METHOD__ )->fetchResultSet();
		foreach ( $pages as $page ) {
			$old = Title::makeTitle( $page->page_namespace, $page->page_title );
			$new = Title::makeTitle( $page->page_namespace, $owner->getName() . substr( $page->page_title, strlen( $from ) ) );
			$this->movePage( $performer, $old, $new );
		}
	}

	/** Joins the histories when both pages exist. */
	private function movePage( User $performer, Title $old, Title $new ): void {
		$why = 'second account of the same user';
		$both = $new->exists( IDBAccessObject::READ_LATEST );
		if ( $both ) {
			$content = $this->join( $new, $old );
			// what an admin deleted before stays deleted
			$times = $this->db()->newSelectQueryBuilder()->select( 'rev_timestamp' )->from( 'revision' )
				->where( [ 'rev_page' => $new->getArticleID() ] )->caller( __METHOD__ )->fetchFieldValues();
			$this->check( $new, $this->deletions->newDeletePage( $new->toPageIdentity(), $performer )
				->forceImmediate( true )->deleteUnsafe( $why ) );
		}
		$this->check( $old, $this->moves->newMovePage( $old, $new )->move( $performer, $why, false ) );
		if ( $both ) {
			$new->resetArticleID( false );
			$this->check( $new, $this->restores->newUndeletePage( $new->toPageIdentity(), $performer )
				->setUndeleteOnlyTimestamps( $times )->undeleteUnsafe( $why ) );
			$new->resetArticleID( false );
			$updater = $this->pages->newFromTitle( $new )->newPageUpdater( $performer );
			$updater->setContent( SlotRecord::MAIN, $content )
				->saveRevision( CommentStoreComment::newUnsavedComment( $why ), EDIT_UPDATE | EDIT_MINOR );
			$this->check( $new, $updater->getStatus() );
		}
	}

	/** A talk page gets the text of both, everything else the newest version. */
	private function join( Title $first, Title $second ): Content {
		$one = $this->pages->newFromTitle( $first );
		$two = $this->pages->newFromTitle( $second );
		$one->loadPageData( IDBAccessObject::READ_LATEST );
		$two->loadPageData( IDBAccessObject::READ_LATEST );
		$a = $one->getContent();
		$b = $two->getContent();
		if ( !$a || !$b || $a->equals( $b ) || $a->isRedirect() || $b->isRedirect() ) {
			return ( !$a || $a->isRedirect() ? $b : $a ) ?? new WikitextContent( '' );
		}
		if ( $first->isTalkPage() && $a instanceof WikitextContent && $b instanceof WikitextContent ) {
			return new WikitextContent( rtrim( $a->getText() ) . "\n\n" . ltrim( $b->getText() ) );
		}
		return $one->getTimestamp() > $two->getTimestamp() ? $a : $b;
	}

	private function check( Title $page, StatusValue $status ): void {
		if ( !$status->isOK() ) {
			$problem = wfMessage( $status->getMessages()[0] )->inLanguage( 'en' )->text();
			throw new RuntimeException( "{$page->getPrefixedText()}: $problem" );
		}
	}

	private function asMaintenance( callable $work ): mixed {
		$performer = User::newSystemUser( User::MAINTENANCE_SCRIPT_USER, [ 'steal' => true ] );
		$rights = $this->permissions->addTemporaryUserRights( $performer, [ 'read', 'edit', 'move', 'suppressredirect', 'renameuser' ] );
		return $work( $performer );
	}

	/** The name belongs to someone else now, so the user gets the name that it has on Wikimedia. */
	private function free( User $user, ?int $id ): void {
		$name = $user->getName();
		$account = $id ? $this->global->byId( $id ) : null;
		$new = $account && $account['name'] !== $name && !$this->local( $account['name'] ) ? $account['name'] : null;
		$this->rename( $user, $new ?? $this->unused( "$name (old account)" ), 'someone else has this name on Wikimedia now', false );
		$this->map( $user, $new );
	}

	private function unused( string $name ): string {
		$try = $name;
		for ( $i = 2; $this->local( $try ); $i++ ) {
			$try = "$name $i";
		}
		return $try;
	}

	private function rename( User $user, string $new, string $why, bool $redirect = true ): void {
		$old = $user->getName();
		if ( $old === $new ) {
			return;
		}
		$options = [ 'movePages' => true, 'suppressRedirect' => !$redirect ];
		$status = $this->asMaintenance( fn ( User $performer ) =>
			$this->renames->newRenameUser( $performer, $user, $new, $why, $options )->renameUnsafe() );
		if ( !$status->isOK() ) {
			$problem = wfMessage( $status->getMessages()[0] )->inLanguage( 'en' )->text();
			if ( $this->local( $new )?->getId() !== $user->getId() ) {
				throw new RuntimeException( "could not rename $old to $new: $problem" );
			}
			// only a user page could not be moved
			$this->logger->warning( "pages of $new: $problem" );
			$this->done[] = "pages of $new: $problem";
		}
		$this->forget( $user );
		$this->logger->info( "renamed $old to $new: $why" );
		$this->done[] = "renamed $old to $new: $why";
	}

	/** Drops what is cached about a user, a login that goes on has to see the new name. */
	private function forget( User $user ): void {
		$user->clearInstanceCache( 'id' );
		$this->cache->delete( $this->cache->makeGlobalKey( 'user', 'id', $this->db()->getDomainID(), $user->getId() ), 0 );
		$this->cache->clearProcessCache();
	}

	/** Which name on Wikimedia logs in as this user. */
	private function map( User $user, ?string $name ): void {
		$db = $this->db();
		$db->newDeleteQueryBuilder()->deleteFrom( self::MAPPING )
			->where( [ 'wsoauth_user' => $user->getId(), 'wsoauth_provider_id' => $this->provider ] )->caller( __METHOD__ )->execute();
		if ( $name !== null ) {
			$db->newReplaceQueryBuilder()->replaceInto( self::MAPPING )->uniqueIndexFields( [ 'wsoauth_remote_name', 'wsoauth_provider_id' ] )
				->row( [ 'wsoauth_user' => $user->getId(), 'wsoauth_remote_name' => $name, 'wsoauth_provider_id' => $this->provider ] )
				->caller( __METHOD__ )->execute();
		}
	}

	private function hasLogin( User $user ): bool {
		return (bool)$this->db()->newSelectQueryBuilder()->select( '1' )->from( self::MAPPING )
			->where( [ 'wsoauth_user' => $user->getId(), 'wsoauth_provider_id' => $this->provider ] )->caller( __METHOD__ )->fetchField();
	}

	/** The login is taken away from a user whose name was needed. */
	private function hadLogin( User $user ): bool {
		return $this->hasLogin( $user ) || str_ends_with( $user->getName(), ' (old account)' );
	}

	private function link( User $user, int $id ): void {
		$this->db()->newInsertQueryBuilder()->insertInto( 'wikimedia_accounts' )
			->row( [ 'wa_user' => $user->getId(), 'wa_global' => $id ] )->caller( __METHOD__ )->execute();
	}

	private function globalId( User $user ): ?int {
		$id = $this->db()->newSelectQueryBuilder()->select( 'wa_global' )->from( 'wikimedia_accounts' )
			->where( [ 'wa_user' => $user->getId() ] )->caller( __METHOD__ )->fetchField();
		return $id ? (int)$id : null;
	}

	private function byGlobalId( int $id ): ?User {
		$user = $this->db()->newSelectQueryBuilder()->select( 'wa_user' )->from( 'wikimedia_accounts' )
			->where( [ 'wa_global' => $id ] )->caller( __METHOD__ )->fetchField();
		return $user ? $this->load( (int)$user ) : null;
	}

	/** Without the caches, they don't know yet what was renamed a moment ago. */
	private function local( string $name ): ?User {
		$id = $this->db()->newSelectQueryBuilder()->select( 'user_id' )->from( 'user' )
			->where( [ 'user_name' => $name ] )->caller( __METHOD__ )->fetchField();
		return $id ? $this->load( (int)$id ) : null;
	}

	private function load( int $id ): ?User {
		$user = $this->users->newFromId( $id );
		$user->load( IDBAccessObject::READ_LATEST );
		return $user->isRegistered() ? $user : null;
	}

	/** A login and the job must not work on the same accounts at once. */
	private function locked( callable $work ): void {
		$db = $this->db();
		if ( !$db->lock( 'wikimedia-accounts', __METHOD__, 10 ) ) {
			throw new RuntimeException( 'the accounts are locked' );
		}
		try {
			$work();
		} finally {
			$db->unlock( 'wikimedia-accounts', __METHOD__ );
		}
	}

	private function db(): IDatabase {
		return $this->connections->getPrimaryDatabase();
	}
}
