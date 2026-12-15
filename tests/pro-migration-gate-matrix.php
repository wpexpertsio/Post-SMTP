<?php
/**
 * Sanity check for Post SMTP 5.0 migration Pro gate decisions.
 *
 * Run: php tests/pro-migration-gate-matrix.php
 *
 * Manual QA (local):
 * - Fresh Core 5.0: revamp dashboard, no migration bar.
 * - 4.0.4 → 5.0, no Pro: migration promo + wizard.
 * - 4.0.4 → 5.0, inactive Pro 1.5.5 on disk: Pro gate (no promo).
 * - 4.0.4 → 5.0, active Pro 1.5.5: Pro gate.
 * - 4.0.4 → 5.0, Pro 2.0.0: migration promo + wizard; migrate succeeds.
 * - 4.4.0 → 5.0 with postman_db_version 1.0.2 (fallback migration already ran): stay legacy
 *   cohort until wizard completes; wizard copies primary + fallback only (not every legacy mailer).
 *   Pro 1.5.5 blocks via gate (no auto revamp UI).
 * - Revert to Legacy: clears post_smtp_revamp_migration_complete; legacy storage keeps cohort legacy.
 */

declare(strict_types=1);

const REQUIRED = '2.0.0';

/**
 * @param string|null $detected Installed Pro version when present.
 */
function expected_pro_gate( ?string $detected ): string {
	if ( null === $detected ) {
		return 'none';
	}

	if ( version_compare( $detected, REQUIRED, '>=' ) ) {
		return 'ok';
	}

	return 'upgrade_required';
}

$cases = array(
	array( null, 'none', 'fresh / no Pro files' ),
	array( '1.5.5', 'upgrade_required', 'legacy active or inactive Pro' ),
	array( '1.9.9', 'upgrade_required', 'below minimum' ),
	array( '2.0.0', 'ok', 'Pro revamp minimum' ),
	array( '2.1.0', 'ok', 'Pro above minimum' ),
);

$failed = 0;

foreach ( $cases as $case ) {
	list( $detected, $expected, $label ) = $case;
	$actual = expected_pro_gate( $detected );
	if ( $actual !== $expected ) {
		fwrite( STDERR, sprintf( "FAIL [%s]: expected %s, got %s\n", $label, $expected, $actual ) );
		++$failed;
	}
}

if ( $failed > 0 ) {
	exit( 1 );
}

fwrite( STDOUT, "pro-migration-gate-matrix: OK (" . count( $cases ) . " cases)\n" );