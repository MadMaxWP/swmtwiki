<?php
// ==========================================================================
// LocalSettings of https://swmtwiki.toolforge.org
//
// THIS FILE IS PUBLICLY VIEWABLE!!
// Secrets are in envvars, see README.md.
// ==========================================================================

// Protect against web entry
if ( !defined( 'MEDIAWIKI' ) ) {
	exit;
}

$wgSecretKey = getenv( 'MW_SECRET_KEY' );
$wgUpgradeKey = getenv( 'MW_UPGRADE_KEY' );
$wgOAuthClientId = getenv( 'OAUTH_CLIENT_ID' );
$wgOAuthClientSecret = getenv( 'OAUTH_CLIENT_SECRET' );

$wgSitename = 'SWMT Wiki';

$wlToolName = 'swmtwiki';
$wgServer = "https://{$wlToolName}.toolforge.org";

$wgScriptPath = '/w';
$wgArticlePath = '/wiki/$1';
$wgResourceBasePath = $wgScriptPath;

$wgMetaNamespace = 'Project';
$wgFavicon = "$wgScriptPath/images/0/04/Favicon.svg";
$wgLogos = [
	'svg' => "$wgScriptPath/images/6/6f/Logo.svg",
	'icon' => "$wgScriptPath/images/6/6f/Logo.svg",
];

$wgEnableEmail = true;
$wgEnableUserEmail = true;
$wgSMTP = [ 'host' => 'mail.tools.wmcloud.org', 'port' => 25, 'auth' => false, 'localhost' => 'swmtwiki.toolforge.org' ];
// replies go to the maintainers
$wgEmergencyContact = 'swmtwiki.wiki@toolforge.org';
$wgPasswordSender = 'swmtwiki.wiki@toolforge.org';
$wgEnotifUserTalk = false;
$wgEnotifWatchlist = false;
$wgEmailAuthentication = true;

$wgAllowUserCss = true;
$wgAllowUserJs = true;

// ==========================================================================
// Database settings
$wgDBtype = 'mysql';
$wgDBserver = 'tools.db.svc.wikimedia.cloud';
$wgDBuser = getenv( 'TOOL_TOOLSDB_USER' );
$wgDBpassword = getenv( 'TOOL_TOOLSDB_PASSWORD' );
$wgDBname = "{$wgDBuser}__mediawiki";
$wgDBprefix = '';
$wgDBTableOptions = 'ENGINE=InnoDB, DEFAULT CHARSET=binary';
// ==========================================================================

// ==========================================================================
// Cache settings
$wgMainCacheType = CACHE_ACCEL;
$wgSessionCacheType = CACHE_DB;
$wgMemCachedServers = [];
// Store session data for 24 hours and remember logins for 90 days.
$wgObjectCacheSessionExpiry = 86400;
$wgRememberMe = 'always';
$wgExtendedLoginCookieExpiration = 90 * 86400;
$wgCacheDirectory = '/tmp';  // This is ephemeral storage within the container
// bin/build.sh makes the english messages, other languages are made when needed
$wgLocalisationCacheConf['store'] = 'array';
$wgLocalisationCacheConf['storeDirectory'] = getenv( 'MW_L10N_DIR' ) ?: '/tmp/l10n';
// forget cached pages after every build
if ( is_readable( "$IP/build-time" ) ) {
	$wgCacheEpoch = max( $wgCacheEpoch, trim( file_get_contents( "$IP/build-time" ) ) );
}
// ==========================================================================

$wgEnableUploads = false;
$wgPingback = false;

$wgShowExceptionDetails = true;

$wgShellLocale = 'C.UTF-8';
$wgLanguageCode = 'en';
$wgLocaltimezone = 'UTC';

// Changing this will log out all existing sessions.
$wgAuthenticationTokenVersion = '1';

// For attaching licensing metadata to pages, and displaying an
// appropriate copyright notice / icon. GNU Free Documentation
// License and Creative Commons licenses are supported so far.
$wgRightsPage = ''; # Set to the title of a wiki page that describes your license/copyright
$wgRightsUrl = 'https://creativecommons.org/licenses/by-sa/3.0/';
$wgRightsText = 'Creative Commons Attribution-ShareAlike';
$wgRightsIcon = "$wgResourceBasePath/resources/assets/licenses/cc-by-sa.png";

// Path to the GNU diff3 utility. Used for conflict resolution.
$wgDiff3 = "/usr/bin/diff3";

$wgMemoryLimit = '2G';

// the pages are stored with these numbers, without this nobody can see them
$wgExtraNamespaces[3000] = 'LTA';
$wgExtraNamespaces[3001] = 'LTA_talk';
$wgNamespacesWithSubpages[3000] = true;
$wgNamespacesWithSubpages[3001] = true;
$wgContentNamespaces[] = 3000;
$wgNamespacesToBeSearchedDefault[3000] = true;
$wgArticleCountMethod = 'any';

$wgNamespacesWithSubpages[NS_MAIN] = true;
$wgNamespacesWithSubpages[NS_MEDIAWIKI] = true;
$wgNamespacesWithSubpages[NS_TEMPLATE] = true;

// ==========================================================================
// Enabled skins.
wfLoadSkin( 'MinervaNeue' );
wfLoadSkin( 'Vector' );

$wgDefaultSkin = "vector-2022";

// ==========================================================================
// Enabled extensions. Most of the extensions are enabled by adding
// wfLoadExtension( 'ExtensionName' );
// Check specific extension documentation for more details.
wfLoadExtension( 'CodeEditor' );
wfLoadExtension( 'Gadgets' );
wfLoadExtension( 'InputBox' );
wfLoadExtension( 'Linter' );
wfLoadExtension( 'MobileFrontend' );
wfLoadExtension( 'SyntaxHighlight_GeSHi' );
wfLoadExtension( 'TemplateData' );
wfLoadExtension( 'TemplateStyles' );
wfLoadExtension( 'VisualEditor' );
wfLoadExtension( 'WikiEditor' );

wfLoadExtension( 'PluggableAuth' );
$wgPluggableAuth_EnableAutoLogin = false;
$wgPluggableAuth_EnableLocalLogin = false;
// signature, email and real name are not taken from wikimedia, users set them here
$wgPluggableAuth_EnableLocalProperties = true;

// only these groups can read, edit and move
foreach ( [ 'read', 'edit', 'move' ] as $wlRight ) {
	$wgGroupPermissions['*'][$wlRight] = false;
	$wgGroupPermissions['user'][$wlRight] = false;
	foreach ( [ 'editor', 'sysop', 'bureaucrat', 'bot' ] as $wlGroup ) {
		$wgGroupPermissions[$wlGroup][$wlRight] = true;
	}
}
// everyone can see the main page, and users their own user page, talk page and preferences
$wgWhitelistRead = [ 'Main Page' ];
$wgHooks['TitleReadWhitelist'][] = static function ( $title, $user, &$whitelisted ) {
	if ( !$user->isRegistered() ) {
		return;
	}
	$ownPage = $title->inNamespaces( NS_USER, NS_USER_TALK ) && $title->getText() === $user->getName();
	$ownSpecial = array_filter(
		[ 'Preferences', 'ChangeEmail', 'Confirmemail', 'Mypage', 'Mytalk' ],
		static fn ( $name ) => $title->isSpecial( $name )
	);
	if ( $ownPage || $ownSpecial ) {
		$whitelisted = true;
	}
};

// user rights
$wgGroupPermissions['*']['createaccount'] = false;
$wgGroupPermissions['*']['autocreateaccount'] = true;
$wgGroupPermissions['*']['editmyoptions'] = false;
$wgGroupPermissions['user']['editmyoptions'] = true;
$wgGroupPermissions['sysop']['interwiki'] = true;

// allow sysops to manually grant and revoke the editor user group
$wgAddGroups['sysop'][] = 'editor';
$wgRemoveGroups['sysop'][] = 'editor';

$wgAutoloadClasses['EditorPromotion'] = "$IP/../../bin/EditorPromotion.php";
$wgHooks['LocalUserCreated'][] = 'EditorPromotion::onLocalUserCreated';

wfLoadExtension( 'QuickInstantCommons' );
// https://foundation.wikimedia.org/wiki/Policy:Wikimedia_Foundation_User-Agent_Policy
$wgQuickInstantCommonsUserAgentInfo = "{$wgServer}; {$wlToolName}.maintainers@toolforge.org";
// https://www.mediawiki.org/wiki/Common_thumbnail_sizes
$wgThumbnailSteps = [ 20, 40, 60, 120, 250, 330, 500, 960, 1280, 1920, 3840 ];
$wgThumbnailStepsRatio = 1;

wfLoadExtension( 'WSOAuth' );
$wgOAuthUri = 'https://meta.wikimedia.org/w/index.php?title=Special:OAuth';
// $wgOAuthClientId in PrivateSettings.php (not really secret)
// $wgOAuthClientSecret in PrivateSettings.php
$wgPluggableAuth_Config['wikimedia'] = [
	'plugin' => 'WSOAuth',
	'buttonLabelMessage' => 'wikimedia-login-button-label',
	'data' => [
		'type' => 'mediawiki',
		'uri' => $wgOAuthUri,
		'clientId' => $wgOAuthClientId,
		'clientSecret' => $wgOAuthClientSecret,
		'migrateUsersByUsername' => true,
	],
];

// users who are renamed on wikimedia keep their account here
wfLoadExtension( 'UserMerge' );
wfLoadExtension( 'WikimediaAccounts' );

wfLoadExtension( 'ParserFunctions' );
$wgPFEnableStringFunctions = true;

wfLoadExtension( 'Scribunto' );
$wgScribuntoDefaultEngine = 'luastandalone';
$wgScribuntoUseGeSHi = true;
$wgScribuntoUseCodeEditor = true;

wfLoadExtension( 'CodeMirror' );
$wgDefaultUserOptions['usecodemirror'] = 1;

wfLoadExtension( 'JsonConfig' );
$wgJsonConfigEnableLuaSupport = true;
$wgJsonConfigModels['Tabular.JsonConfig'] = 'JsonConfig\JCTabularContent';
$wgJsonConfigs['Tabular.JsonConfig'] = [
	'namespace' => 486,
	'nsName' => 'Data',
	// page name must end in ".tab", and contain at least one symbol
	'pattern' => '/.\.tab$/',
	'license' => 'CC0-1.0',
	'isLocal' => false,
];
$wgJsonConfigModels['Map.JsonConfig'] = 'JsonConfig\JCMapDataContent';
$wgJsonConfigs['Map.JsonConfig'] = [
	'namespace' => 486,
	'nsName' => 'Data',
	// page name must end in ".map", and contain at least one symbol
	'pattern' => '/.\.map$/',
	'license' => 'CC0-1.0',
	'isLocal' => false,
];
$wgJsonConfigInterwikiPrefix = 'commons';
$wgJsonConfigs['Tabular.JsonConfig']['remote'] = [
	'url' => 'https://commons.wikimedia.org/w/api.php'
];
$wgJsonConfigs['Map.JsonConfig']['remote'] = [
	'url' => 'https://commons.wikimedia.org/w/api.php'
];

wfLoadExtension( 'TitleKey' );
$wgSearchType = MediaWiki\Extension\TitleKey\SearchEngineMySQL::class;

// errors go to the logs of the container: toolforge jobs logs web
foreach ( [ 'exception', 'error', 'fatal', 'OAuth', 'PluggableAuth', 'WikimediaAccounts' ] as $wlChannel ) {
	$wgDebugLogGroups[$wlChannel] = 'php://stderr';
}

wfLoadExtension( 'Echo' );
$wgEchoUseJobQueue = false;
wfLoadExtension( 'Thanks' );
wfLoadExtension( 'DiscussionTools' );
