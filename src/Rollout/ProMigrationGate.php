<?php
/**
 * Post SMTP Pro compatibility for Core 5.0 guided migration.
 *
 * @package PostSMTP\Rollout
 */

namespace PostSMTP\Rollout;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ProMigrationGate {

	public const REQUIRED_VERSION = '2.0.0';

	/**
	 * Known Pro plugin bootstrap paths (relative to wp-content/plugins).
	 *
	 * @var list<string>
	 */
	private const PLUGIN_CANDIDATES = array(
		'post-smtp-pro/post-smtp-pro.php',
	);

	/**
	 * @return array{
	 *     pro_gate: string,
	 *     pro_required_version: string,
	 *     pro_detected_version: ?string,
	 *     pro_plugin_file: ?string,
	 *     pro_is_active: bool,
	 *     pro_error: ?string
	 * }
	 */
	public static function getSnapshot(): array {
		$required     = self::getRequiredVersion();
		$plugin_file  = self::findInstalledPluginFile();
		$is_active    = false;
		$detected     = null;

		if ( defined( 'POST_SMTP_PRO_VERSION' ) ) {
			$detected  = (string) POST_SMTP_PRO_VERSION;
			$is_active = true;
			if ( ! $plugin_file ) {
				$plugin_file = self::PLUGIN_CANDIDATES[0];
			}
		} elseif ( $plugin_file ) {
			$detected  = self::readPluginVersion( $plugin_file );
			$is_active = function_exists( 'is_plugin_active' ) && is_plugin_active( $plugin_file );
		}

		$base = array(
			'pro_required_version' => $required,
			'pro_detected_version' => $detected,
			'pro_plugin_file'      => $plugin_file,
			'pro_is_active'        => $is_active,
		);

		if ( ! $plugin_file && null === $detected ) {
			return array_merge(
				$base,
				array(
					'pro_gate'   => 'none',
					'pro_error'  => null,
				)
			);
		}

		if ( null !== $detected && version_compare( $detected, $required, '>=' ) ) {
			return array_merge(
				$base,
				array(
					'pro_gate'  => 'ok',
					'pro_error' => null,
				)
			);
		}

		$version_label = null !== $detected ? $detected : __( 'unknown', 'post-smtp' );

		return array_merge(
			$base,
			array(
				'pro_gate'  => 'upgrade_required',
				'pro_error' => self::buildBlockingMessage( $version_label, $required, $is_active ),
			)
		);
	}

	public static function allowsMigration(): bool {
		$gate = self::getSnapshot()['pro_gate'];

		return 'none' === $gate || 'ok' === $gate;
	}

	public static function isBlocked(): bool {
		return 'upgrade_required' === self::getSnapshot()['pro_gate'];
	}

	public static function getBlockingMessage(): ?string {
		$snapshot = self::getSnapshot();

		return $snapshot['pro_error'];
	}

	public static function getRequiredVersion(): string {
		$required = apply_filters( 'post_smtp_migration_required_pro_version', self::REQUIRED_VERSION );

		return is_string( $required ) && '' !== $required ? $required : self::REQUIRED_VERSION;
	}

	private static function buildBlockingMessage( string $detected, string $required, bool $is_active ): string {
		if ( $is_active ) {
			return sprintf(
				/* translators: 1: Detected Post SMTP Pro version. 2: Minimum required Pro version. */
				__(
					'Post SMTP Pro version %1$s is active. Update to version %2$s or higher, or deactivate and remove the plugin before migrating.',
					'post-smtp'
				),
				$detected,
				$required
			);
		}

		return sprintf(
			/* translators: 1: Detected Post SMTP Pro version. 2: Minimum required Pro version. */
			__(
				'Post SMTP Pro version %1$s is installed but not active. Remove it from Plugins, or replace it with version %2$s or higher before migrating.',
				'post-smtp'
			),
			$detected,
			$required
		);
	}

	private static function findInstalledPluginFile(): ?string {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$plugins = get_plugins();

		foreach ( self::PLUGIN_CANDIDATES as $candidate ) {
			if ( isset( $plugins[ $candidate ] ) ) {
				return $candidate;
			}
		}

		foreach ( $plugins as $file => $data ) {
			if ( ! is_array( $data ) ) {
				continue;
			}

			$name = isset( $data['Name'] ) ? (string) $data['Name'] : '';
			if ( 'Post SMTP Pro' === $name ) {
				return $file;
			}
		}

		return null;
	}

	private static function readPluginVersion( string $plugin_file ): ?string {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$plugins = get_plugins();
		if ( ! isset( $plugins[ $plugin_file ]['Version'] ) ) {
			return null;
		}

		$version = (string) $plugins[ $plugin_file ]['Version'];

		return '' !== $version ? $version : null;
	}
}