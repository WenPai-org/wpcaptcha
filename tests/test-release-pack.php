<?php
/**
 * Standalone PHP 7.4+ verification suite for WPCaptcha commercial release pack:
 * - uninstall.php (cleanup, keep_data_on_uninstall, wenpai_site_binding safety)
 * - readme.txt (WordPress/WenPai directory standard)
 * - PLUGIN-INTEROP.md (API, hooks, CLI, Abilities, coexistence)
 * - languages/wpcaptcha.pot (valid UTF-8 gettext POT catalog)
 * - scripts/build-release-zip.sh (deterministic zip + SHA-256 + contents audit)
 *
 * Run: php tests/test-release-pack.php
 *
 * @package WPCaptcha
 */

$root = dirname( __DIR__ );

$GLOBALS['wpc_test_passed'] = 0;
$GLOBALS['wpc_test_failed'] = 0;

/**
 * Simple assertion helper.
 *
 * @param bool   $condition Expected truthy condition.
 * @param string $message   Assertion description.
 * @return void
 */
function wpc_assert( $condition, $message ) {
	if ( $condition ) {
		$GLOBALS['wpc_test_passed']++;
		echo "[PASS] {$message}\n";
	} else {
		$GLOBALS['wpc_test_failed']++;
		echo "[FAIL] {$message}\n";
	}
}

/**
 * Recursively remove a temporary directory.
 *
 * @param string $dir Directory path.
 * @return void
 */
function wpc_rrmdir( $dir ) {
	if ( ! is_dir( $dir ) ) {
		return;
	}
	$items = scandir( $dir );
	if ( ! is_array( $items ) ) {
		return;
	}
	foreach ( $items as $item ) {
		if ( '.' === $item || '..' === $item ) {
			continue;
		}
		$path = $dir . '/' . $item;
		if ( is_dir( $path ) && ! is_link( $path ) ) {
			wpc_rrmdir( $path );
		} else {
			@unlink( $path );
		}
	}
	@rmdir( $dir );
}

// -----------------------------------------------------------------------------
// Mock WordPress option/transient environment for uninstall.php verification.
// -----------------------------------------------------------------------------
$GLOBALS['wp_mock_options']    = array();
$GLOBALS['wp_mock_transients'] = array();

if ( ! function_exists( 'get_option' ) ) {
	function get_option( $name, $default = false ) {
		return array_key_exists( $name, $GLOBALS['wp_mock_options'] )
			? $GLOBALS['wp_mock_options'][ $name ]
			: $default;
	}
}

if ( ! function_exists( 'delete_option' ) ) {
	function delete_option( $name ) {
		unset( $GLOBALS['wp_mock_options'][ $name ] );
		return true;
	}
}

if ( ! function_exists( 'delete_transient' ) ) {
	function delete_transient( $name ) {
		unset( $GLOBALS['wp_mock_transients'][ $name ] );
		return true;
	}
}

if ( ! function_exists( 'get_current_user_id' ) ) {
	function get_current_user_id() {
		return 7;
	}
}

if ( ! function_exists( 'is_multisite' ) ) {
	function is_multisite() {
		return false;
	}
}

/**
 * Seed mock options and transients before running uninstall.php.
 *
 * @param bool $keep_data Value for keep_data_on_uninstall.
 * @return void
 */
function wpc_seed_uninstall_state( $keep_data ) {
	$GLOBALS['wp_mock_options'] = array(
		'wpcaptcha_settings'                 => array(
			'primary_engine'         => 'wordyeah',
			'keep_data_on_uninstall' => $keep_data,
		),
		'wpcaptcha_daily_stats'              => array( '2026-12-04' => array( 'verified' => 12 ) ),
		'wpcaptcha_failopen_count'           => 2,
		'wpcaptcha_l1_signing_secret'        => 'secret-key-for-l1',
		'wpcaptcha_license_entitlement_cache' => array( 'tier' => 'pro', 'checked_at' => 1700000000 ),
		'wenpai_site_binding'                => array( 'bound' => true, 'site_id' => 'wp-site-001' ),
	);

	$GLOBALS['wp_mock_transients'] = array(
		'wpcaptcha_cb_wordyeah'        => array( 'failures' => 3 ),
		'wpcaptcha_cb_turnstile'       => array( 'failures' => 1 ),
		'wpcaptcha_cb_recaptcha'       => array( 'failures' => 2 ),
		'wpcaptcha_admin_probe_result' => array( 'all_ok' => true ),
		'wpcaptcha_license_entitlement' => array( 'tier' => 'pro' ),
		'wpcaptcha_admin_notice_7'     => array( 'level' => 'ok', 'message' => 'Saved' ),
		'unrelated_plugin_transient'   => array( 'keep' => true ),
	);
}

// -----------------------------------------------------------------------------
// 1. Uninstall guard and behavior tests.
// -----------------------------------------------------------------------------
$uninstall_file = $root . '/uninstall.php';
$uninstall_src  = file_exists( $uninstall_file ) ? (string) file_get_contents( $uninstall_file ) : '';

wpc_assert(
	false !== strpos( $uninstall_src, "defined( 'WP_UNINSTALL_PLUGIN' )" ),
	'uninstall.php defines WP_UNINSTALL_PLUGIN guard'
);

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	define( 'WP_UNINSTALL_PLUGIN', true );
}

// 1a. keep_data_on_uninstall = true preserves wpcaptcha_settings and wenpai_site_binding.
wpc_seed_uninstall_state( true );
require $uninstall_file;

wpc_assert(
	isset( $GLOBALS['wp_mock_options']['wpcaptcha_settings'] ),
	'uninstall.php honors keep_data_on_uninstall = true (wpcaptcha_settings preserved)'
);
wpc_assert(
	isset( $GLOBALS['wp_mock_options']['wenpai_site_binding'] )
	&& 'wp-site-001' === $GLOBALS['wp_mock_options']['wenpai_site_binding']['site_id'],
	'uninstall.php preserves wenpai_site_binding when keep_data_on_uninstall = true'
);

// 1b. keep_data_on_uninstall = false deletes all WPCaptcha data but preserves wenpai_site_binding.
wpc_seed_uninstall_state( false );
require $uninstall_file;

$deleted_options = array(
	'wpcaptcha_settings',
	'wpcaptcha_daily_stats',
	'wpcaptcha_failopen_count',
	'wpcaptcha_l1_signing_secret',
	'wpcaptcha_license_entitlement_cache',
);
foreach ( $deleted_options as $opt ) {
	wpc_assert(
		! array_key_exists( $opt, $GLOBALS['wp_mock_options'] ),
		"uninstall.php deletes option {$opt}"
	);
}

$deleted_transients = array(
	'wpcaptcha_cb_wordyeah',
	'wpcaptcha_cb_turnstile',
	'wpcaptcha_cb_recaptcha',
	'wpcaptcha_admin_probe_result',
	'wpcaptcha_license_entitlement',
	'wpcaptcha_admin_notice_7',
);
foreach ( $deleted_transients as $tr ) {
	wpc_assert(
		! array_key_exists( $tr, $GLOBALS['wp_mock_transients'] ),
		"uninstall.php deletes transient {$tr}"
	);
}

wpc_assert(
	isset( $GLOBALS['wp_mock_options']['wenpai_site_binding'] )
	&& 'wp-site-001' === $GLOBALS['wp_mock_options']['wenpai_site_binding']['site_id'],
	'uninstall.php NEVER touches wenpai_site_binding'
);
wpc_assert(
	isset( $GLOBALS['wp_mock_transients']['unrelated_plugin_transient'] ),
	'uninstall.php does not delete unrelated plugin transients'
);

// -----------------------------------------------------------------------------
// 2. readme.txt compliance tests.
// -----------------------------------------------------------------------------
$readme_file = $root . '/readme.txt';
$readme_src  = file_exists( $readme_file ) ? (string) file_get_contents( $readme_file ) : '';

wpc_assert( false !== strpos( $readme_src, 'Stable tag: 1.0.2' ), 'readme.txt has Stable tag 1.0.2' );
wpc_assert( false !== strpos( $readme_src, '= 1.0.2 =' ), 'readme.txt Changelog includes 1.0.2 section' );
wpc_assert( false !== strpos( $readme_src, 'Requires at least: 6.2' ), 'readme.txt has Requires at least 6.2' );
wpc_assert( false !== strpos( $readme_src, 'Tested up to: 7.2' ), 'readme.txt has Tested up to 7.2' );
wpc_assert( false !== strpos( $readme_src, 'Requires PHP: 7.4' ), 'readme.txt has Requires PHP 7.4' );
wpc_assert( false !== strpos( $readme_src, 'License: GPLv2 or later' ), 'readme.txt has License GPLv2 or later' );
$main_php_src = file_exists( $root . '/wpcaptcha.php' ) ? (string) file_get_contents( $root . '/wpcaptcha.php' ) : '';
wpc_assert( false !== strpos( $main_php_src, 'Plugin Name: 文派验证' ), 'wpcaptcha.php has pure-Chinese Plugin Name header' );
wpc_assert( false !== strpos( $main_php_src, 'Version: 1.0.2' ), 'wpcaptcha.php has Version 1.0.2 header' );
wpc_assert( false !== strpos( $main_php_src, "define( 'WPCAPTCHA_VERSION', '1.0.2' );" ), 'wpcaptcha.php defines WPCAPTCHA_VERSION 1.0.2' );
wpc_assert( version_compare( '1.0.2', '1.0.1', '>' ), 'Version 1.0.2 strictly increments 1.0.1' );
wpc_assert( false !== strpos( $main_php_src, 'Requires at least: 6.2' ), 'wpcaptcha.php has Requires at least 6.2' );
wpc_assert( false !== strpos( $main_php_src, 'Requires PHP: 7.4' ), 'wpcaptcha.php has Requires PHP 7.4' );
wpc_assert( false !== strpos( $main_php_src, 'Text Domain: wpcaptcha' ), 'wpcaptcha.php has Text Domain wpcaptcha' );
wpc_assert( false !== strpos( $main_php_src, 'Domain Path: /languages' ), 'wpcaptcha.php has Domain Path /languages' );
wpc_assert( false !== strpos( $main_php_src, 'Update URI: https://updates.wenpai.net' ), 'wpcaptcha.php has Update URI https://updates.wenpai.net' );
wpc_assert( false !== strpos( $main_php_src, 'License: GPLv2 or later' ), 'wpcaptcha.php License header matches readme.txt (GPLv2 or later)' );
wpc_assert( false !== strpos( $readme_src, 'recaptcha.net' ), 'readme.txt documents official recaptcha.net' );
wpc_assert( false !== strpos( $readme_src, 'Fail-Open L1' ), 'readme.txt documents Fail-Open L1' );
wpc_assert( false !== strpos( $readme_src, 'wenpai-admin-ui' ), 'readme.txt documents wenpai-admin-ui' );

// -----------------------------------------------------------------------------
// 3. PLUGIN-INTEROP.md contract tests.
// -----------------------------------------------------------------------------
$interop_file = $root . '/PLUGIN-INTEROP.md';
$interop_src  = file_exists( $interop_file ) ? (string) file_get_contents( $interop_file ) : '';

$interop_tokens = array(
	'wpcaptcha_is_available',
	'wpcaptcha_supports',
	'wpcaptcha_verify_token',
	'wpcaptcha_render_widget',
	'wpcaptcha_boot',
	'wpcaptcha_bypass_request',
	'wpcaptcha_settings',
	'wp wpcaptcha status',
	'wp wpcaptcha doctor',
	'wp wpcaptcha reset-circuit',
	'wpcaptcha/get-status',
	'wpcaptcha/verify-token',
	'wordyeah-captcha',
	'wenpai_site_binding',
);
foreach ( $interop_tokens as $token ) {
	wpc_assert(
		false !== strpos( $interop_src, $token ),
		"PLUGIN-INTEROP.md documents {$token}"
	);
}

// -----------------------------------------------------------------------------
// 4. languages/wpcaptcha.pot validation tests.
// -----------------------------------------------------------------------------
$pot_file = $root . '/languages/wpcaptcha.pot';
$pot_src  = file_exists( $pot_file ) ? (string) file_get_contents( $pot_file ) : '';

wpc_assert( false !== strpos( $pot_src, 'Project-Id-Version: 文派验证 1.0.2' ), 'POT has Project-Id-Version: 文派验证 1.0.2 header' );
wpc_assert( false === strpos( $pot_src, 'gapp-' ), 'POT Report-Msgid-Bugs-To does not leak worktree task directory name' );
wpc_assert( false !== strpos( $pot_src, 'Content-Type: text/plain; charset=UTF-8' ), 'POT has UTF-8 Content-Type header' );
wpc_assert( false !== strpos( $pot_src, 'X-Domain: wpcaptcha' ), 'POT declares X-Domain: wpcaptcha' );
$non_empty_msgids = preg_match_all( '/^msgid\s+"[^"]+"/m', $pot_src );
wpc_assert( is_int( $non_empty_msgids ) && $non_empty_msgids > 0, 'POT is non-empty and contains extracted msgid entries' );

// -----------------------------------------------------------------------------
// 5. Governance check: zero em-dashes and zero banned buzzwords in new files.
// -----------------------------------------------------------------------------
$owned_files = array(
	$root . '/PLUGIN-INTEROP.md',
	$root . '/readme.txt',
	$root . '/uninstall.php',
	$root . '/languages/wpcaptcha.pot',
	$root . '/scripts/build-release-zip.sh',
	$root . '/scripts/build-candidate.py',
	$root . '/scripts/public-docs-gate.py',
	$root . '/scripts/plugin-check.sh',
	$root . '/.forgejo/workflows/wenpai-admin-ui.yml',
);
$banned_words = array(
	"\xe2\x80\x94",
	"\xe2\x80\x94\xe2\x80\x94",
	"\xe9\x97\xad\xe7\x8e\xaf",
	"\xe8\xb5\x8b\xe8\x83\xbd",
	"\xe6\x8a\x93\xe6\x89\x8b",
	"\xe8\x90\xbd\xe5\x9c\xb0",
	"\xe9\xa2\x97\xe7\xb2\x92\xe5\xba\xa6",
);
foreach ( $owned_files as $path ) {
	$content = file_exists( $path ) ? (string) file_get_contents( $path ) : '';
	$clean   = true;
	foreach ( $banned_words as $word ) {
		if ( false !== strpos( $content, $word ) ) {
			$clean = false;
			break;
		}
	}
	wpc_assert( $clean, 'Governance clean (no em-dashes/buzzwords): ' . basename( $path ) );
}

// -----------------------------------------------------------------------------
// 6. Release zip builder verification.
// -----------------------------------------------------------------------------
$builder_script = $root . '/scripts/build-release-zip.sh';
wpc_assert( is_file( $builder_script ), 'scripts/build-release-zip.sh exists' );
wpc_assert( is_executable( $builder_script ), 'scripts/build-release-zip.sh is executable' );

$tmp_out = rtrim( sys_get_temp_dir(), '/' ) . '/wpcaptcha-zip-test-' . uniqid( '', true );
mkdir( $tmp_out, 0755, true );

try {
	$cmd    = escapeshellcmd( $builder_script ) . ' --out-dir ' . escapeshellarg( $tmp_out ) . ' 2>&1';
	$output = array();
	$code   = 0;
	exec( $cmd, $output, $code );

	wpc_assert( 0 === $code, 'build-release-zip.sh exits 0: ' . implode( ' | ', $output ) );

	$zip_path = $tmp_out . '/wpcaptcha-1.0.2.zip';
	$sha_path = $zip_path . '.sha256';

	wpc_assert( is_file( $zip_path ), 'Release zip created at temp out-dir' );
	wpc_assert( is_file( $sha_path ), 'SHA-256 checksum file created at temp out-dir' );

	$actual_sha = is_file( $zip_path ) ? hash_file( 'sha256', $zip_path ) : '';
	$sha_line   = is_file( $sha_path ) ? trim( (string) file_get_contents( $sha_path ) ) : '';
	wpc_assert(
		'' !== $actual_sha && 0 === strpos( $sha_line, $actual_sha . ' ' ),
		'SHA-256 checksum matches generated zip file'
	);

	$entries = array();
	if ( class_exists( 'ZipArchive' ) ) {
		$zip = new ZipArchive();
		$res = $zip->open( $zip_path );
		wpc_assert( true === $res, 'ZipArchive opens release zip cleanly' );
		if ( true === $res ) {
			for ( $i = 0; $i < $zip->numFiles; $i++ ) {
				$entries[] = $zip->getNameIndex( $i );
			}
			$zip->close();
		}
	} else {
		$list_out  = array();
		$list_code = 0;
		exec( 'unzip -Z1 ' . escapeshellarg( $zip_path ) . ' 2>&1', $list_out, $list_code );
		wpc_assert( 0 === $list_code, 'unzip -Z1 lists release zip cleanly' );
		$entries = $list_out;
	}

	$required_entries = array(
		'wpcaptcha/wpcaptcha.php',
		'wpcaptcha/uninstall.php',
		'wpcaptcha/readme.txt',
		'wpcaptcha/LICENSE',
		'wpcaptcha/PLUGIN-INTEROP.md',
		'wpcaptcha/bisheng.json',
		'wpcaptcha/languages/wpcaptcha.pot',
		'wpcaptcha/lib/wenpai-admin-ui/VERSION',
		'wpcaptcha/includes/admin/class-wpcaptcha-admin.php',
		'wpcaptcha/assets/js/wpcaptcha-guard.js',
	);

	foreach ( $required_entries as $req ) {
		wpc_assert(
			in_array( $req, $entries, true ),
			"Release zip contains {$req}"
		);
	}

	$has_tests       = false;
	$has_git         = false;
	$has_scripts     = false;
	$has_lib_scripts = false;
	$has_phpcs       = false;
	$has_dist        = false;
	$has_ds_store    = false;
	$has_bak         = false;

	foreach ( $entries as $entry ) {
		if ( 0 === strpos( $entry, 'wpcaptcha/tests/' ) || false !== strpos( $entry, '/tests/' ) ) {
			$has_tests = true;
		}
		if ( false !== strpos( $entry, '/.git/' ) || '.git/' === substr( $entry, 0, 5 ) ) {
			$has_git = true;
		}
		if ( 0 === strpos( $entry, 'wpcaptcha/scripts/' ) ) {
			$has_scripts = true;
		}
		if ( false !== strpos( $entry, 'lib/wenpai-admin-ui/scripts/' ) ) {
			$has_lib_scripts = true;
		}
		if ( false !== strpos( $entry, 'phpcs.xml.dist' ) ) {
			$has_phpcs = true;
		}
		if ( 0 === strpos( $entry, 'wpcaptcha/dist/' ) ) {
			$has_dist = true;
		}
		if ( false !== strpos( $entry, '.DS_Store' ) ) {
			$has_ds_store = true;
		}
		if ( '.bak' === substr( $entry, -4 ) ) {
			$has_bak = true;
		}
	}

	wpc_assert( ! $has_tests, 'Release zip excludes tests/' );
	wpc_assert( ! $has_git, 'Release zip excludes .git/' );
	wpc_assert( ! $has_scripts, 'Release zip excludes top-level scripts/' );
	wpc_assert( ! $has_lib_scripts, 'Release zip excludes lib/wenpai-admin-ui/scripts/' );
	wpc_assert( ! $has_phpcs, 'Release zip excludes phpcs.xml.dist' );
	wpc_assert( ! $has_dist, 'Release zip excludes dist/' );
	wpc_assert( ! $has_ds_store, 'Release zip excludes .DS_Store' );
	wpc_assert( ! $has_bak, 'Release zip excludes *.bak' );
} finally {
	wpc_rrmdir( $tmp_out );
}

// -----------------------------------------------------------------------------
// 7. Wave A1 Forgejo CI, public-docs-gate, build-candidate.py & plugin-check.sh.
// -----------------------------------------------------------------------------
$ci_workflow = $root . '/.forgejo/workflows/wenpai-admin-ui.yml';
$ci_src      = is_file( $ci_workflow ) ? (string) file_get_contents( $ci_workflow ) : '';
$is_reusable = false !== strpos( $ci_src, 'WenPai-org/ci-workflows/.forgejo/workflows/plugin-standard.yml@main' );
wpc_assert( is_file( $ci_workflow ), '.forgejo/workflows/wenpai-admin-ui.yml exists' );
wpc_assert( false !== strpos( $ci_src, 'runs-on: linux-arm64' ) || false !== strpos( $ci_src, 'runs_on: linux-arm64' ), 'Forgejo CI targets linux-arm64' );
wpc_assert( $is_reusable || false !== strpos( $ci_src, 'uses: actions/checkout@v4' ), 'Forgejo CI uses actions/checkout@v4 or reusable plugin-standard.yml' );
wpc_assert( $is_reusable || false !== strpos( $ci_src, 'wenpai-admin-lint.py' ), 'Forgejo CI runs wenpai-admin-lint.py' );
wpc_assert( false !== strpos( $ci_src, 'php tests/run-tests.php' ) || false !== strpos( $ci_src, 'bash scripts/gate.sh test' ), 'Forgejo CI runs unit tests' );
wpc_assert( $is_reusable || false !== strpos( $ci_src, 'public-docs-gate.py' ), 'Forgejo CI runs public-docs-gate.py' );

$docs_out  = array();
$docs_code = 0;
exec( 'python3 ' . escapeshellarg( $root . '/scripts/public-docs-gate.py' ) . ' --cwd ' . escapeshellarg( $root ) . ' --json 2>&1', $docs_out, $docs_code );
wpc_assert( 0 === $docs_code, 'scripts/public-docs-gate.py exits 0' );

$cand_out  = array();
$cand_code = 0;
exec( 'python3 ' . escapeshellarg( $root . '/scripts/build-candidate.py' ) . ' --check 2>&1', $cand_out, $cand_code );
wpc_assert( 0 === $cand_code, 'scripts/build-candidate.py --check exits 0' );

$pcp_script = $root . '/scripts/plugin-check.sh';
$pcp_src    = is_file( $pcp_script ) ? (string) file_get_contents( $pcp_script ) : '';
wpc_assert( is_file( $pcp_script ) && is_executable( $pcp_script ), 'scripts/plugin-check.sh exists and is executable' );
wpc_assert(
	false !== strpos( $pcp_src, 'IGNORE_CODES="plugin_updater_detected,trademarked_term"' ),
	'scripts/plugin-check.sh ignores only plugin_updater_detected,trademarked_term'
);

$tmp_cand = rtrim( sys_get_temp_dir(), '/' ) . '/wpcaptcha-cand-test-' . uniqid( '', true );
mkdir( $tmp_cand, 0755, true );
try {
	$cand_zip  = $tmp_cand . '/wpcaptcha-1.0.2-candidate.zip';
	$build_out = array();
	$build_rc  = 0;
	exec(
		'python3 ' . escapeshellarg( $root . '/scripts/build-candidate.py' ) . ' --output ' . escapeshellarg( $cand_zip ) . ' 2>&1',
		$build_out,
		$build_rc
	);
	wpc_assert( 0 === $build_rc && is_file( $cand_zip ), 'scripts/build-candidate.py writes candidate zip' );

	$unpack_out = array();
	$unpack_rc  = 0;
	exec(
		'bash ' . escapeshellarg( $pcp_script ) . ' --unpack-only --zip ' . escapeshellarg( $cand_zip ) . ' 2>&1',
		$unpack_out,
		$unpack_rc
	);
	wpc_assert( 0 === $unpack_rc, 'scripts/plugin-check.sh --unpack-only audits unpacked candidate zip cleanly' );
} finally {
	wpc_rrmdir( $tmp_cand );
}

echo "\nSummary: {$GLOBALS['wpc_test_passed']} passed, {$GLOBALS['wpc_test_failed']} failed.\n";
exit( $GLOBALS['wpc_test_failed'] > 0 ? 1 : 0 );
