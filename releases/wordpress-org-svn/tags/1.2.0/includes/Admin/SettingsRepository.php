<?php
/**
 * Settings storage and validation.
 *
 * @package AIPostEditorChat
 */

declare(strict_types=1);

namespace AIPostEditorChat\Admin;

final class SettingsRepository {
	public const OPTION = 'aipec_settings';

	public function defaults(): array {
		return array(
			'schema_version'           => AIPEC_SETTINGS_SCHEMA_VERSION,
			'enabled_providers'        => array(),
			'default_provider'         => 'openai',
			'provider_models'          => array(
				'openai'    => 'gpt-5-mini',
				'anthropic' => 'claude-sonnet-4-5',
			),
			'max_output_tokens'        => array(
				'openai'    => 12000,
				'anthropic' => 12000,
			),
			'allow_provider_switch'    => false,
			'allow_model_switch'       => false,
			'failover_enabled'         => false,
			'failover_provider'        => '',
			'image_generation_enabled' => false,
			'image_provider'           => 'openai',
			'image_model'              => 'gpt-image-1',
			'image_size'               => '1024x1024',
			'image_quality'            => 'low',
			'provider_privacy_urls'    => array(
				'openai'    => 'https://openai.com/policies/privacy-policy/',
				'anthropic' => 'https://www.anthropic.com/legal/privacy',
			),
			'require_privacy_acknowledgement' => true,
			'global_instruction'       => '',
			'apply_mode'               => 'review',
			'include_selection'        => true,
			'history_message_limit'    => 10,
			'history_retention_days'   => 30,
			'allow_authors'            => false,
			'keyboard_shortcuts'       => true,
			'display_quick_actions'    => true,
			'prompt_character_limit'   => 20000,
			'body_character_limit'     => 500000,
			'global_character_limit'   => 12000,
			'max_top_level_blocks'     => 2000,
			'max_operations'           => 50,
			'http_timeout'             => 90,
			'retry_count'              => 1,
			'requests_per_minute'      => 5,
			'daily_request_limit'      => 0,
			'daily_token_budget'       => 0,
			'store_usage_metrics'      => true,
			'debug_logging'            => false,
			'delete_data_on_uninstall' => false,
		);
	}

	public function install_defaults(): void {
		if ( false === get_option( self::OPTION, false ) ) {
			add_option( self::OPTION, $this->defaults(), '', false );
		}
	}

	public function all(): array {
		$value = get_option( self::OPTION, array() );
		return array_replace_recursive( $this->defaults(), is_array( $value ) ? $value : array() );
	}

	public function get( string $key, mixed $fallback = null ): mixed {
		$settings = $this->all();
		return $settings[ $key ] ?? $fallback;
	}

	public function update( array $input ): array {
		$clean = $this->sanitize( array_replace_recursive( $this->all(), $input ) );
		update_option( self::OPTION, $clean, false );
		return $clean;
	}

	public function public_editor_settings(): array {
		$all = $this->all();
		return array(
			'enabledProviders'    => array_values( $all['enabled_providers'] ),
			'defaultProvider'     => $all['default_provider'],
			'providerModels'      => $all['provider_models'],
			'allowProviderSwitch' => $all['allow_provider_switch'],
			'allowModelSwitch'    => $all['allow_model_switch'],
			'imageGeneration'     => array(
				'enabled'  => (bool) $all['image_generation_enabled'],
				'provider' => $all['image_provider'],
				'model'    => $all['image_model'],
			),
			'applyMode'           => $all['apply_mode'],
			'includeSelection'    => $all['include_selection'],
			'promptLimit'         => $all['prompt_character_limit'],
			'bodyLimit'           => $all['body_character_limit'],
			'maxBlocks'           => $all['max_top_level_blocks'],
			'displayQuickActions' => $all['display_quick_actions'],
		);
	}

	public function sanitize( array $value ): array {
		$defaults         = $this->defaults();
		$providers        = array_values( array_intersect( array( 'openai', 'anthropic' ), (array) ( $value['enabled_providers'] ?? array() ) ) );
		$default_provider = sanitize_key( (string) ( $value['default_provider'] ?? 'openai' ) );
		if ( ! in_array( $default_provider, array( 'openai', 'anthropic' ), true ) ) {
			$default_provider = 'openai';
		}

		$models = array();
		$privacy_urls = array();
		foreach ( array( 'openai', 'anthropic' ) as $provider ) {
			$models[ $provider ] = sanitize_text_field( (string) ( $value['provider_models'][ $provider ] ?? $defaults['provider_models'][ $provider ] ) );
			$privacy_urls[ $provider ] = esc_url_raw( (string) ( $value['provider_privacy_urls'][ $provider ] ?? $defaults['provider_privacy_urls'][ $provider ] ) );
		}

		$instruction = (string) ( $value['global_instruction'] ?? '' );
		$instruction = mb_substr( wp_kses( $instruction, array() ), 0, 12000 );
		$apply_mode  = (string) ( $value['apply_mode'] ?? 'review' );
		$apply_mode  = in_array( $apply_mode, array( 'review', 'auto', 'chat_only' ), true ) ? $apply_mode : 'review';
		$image_model = sanitize_text_field( (string) ( $value['image_model'] ?? $defaults['image_model'] ) );
		$image_size  = (string) ( $value['image_size'] ?? $defaults['image_size'] );
		$image_size  = in_array( $image_size, array( '1024x1024', '1536x1024', '1024x1536' ), true ) ? $image_size : $defaults['image_size'];
		$image_quality = (string) ( $value['image_quality'] ?? $defaults['image_quality'] );
		$image_quality = in_array( $image_quality, array( 'low', 'medium', 'high' ), true ) ? $image_quality : $defaults['image_quality'];

		return array(
			'schema_version'           => AIPEC_SETTINGS_SCHEMA_VERSION,
			'enabled_providers'        => $providers,
			'default_provider'         => $default_provider,
			'provider_models'          => $models,
			'max_output_tokens'        => array(
				'openai'    => $this->bounded_int( $value, 'max_output_tokens', 'openai', 256, 32000, 12000 ),
				'anthropic' => $this->bounded_int( $value, 'max_output_tokens', 'anthropic', 256, 32000, 12000 ),
			),
			'allow_provider_switch'    => ! empty( $value['allow_provider_switch'] ),
			'allow_model_switch'       => ! empty( $value['allow_model_switch'] ),
			'failover_enabled'         => ! empty( $value['failover_enabled'] ),
			'failover_provider'        => in_array( (string) ( $value['failover_provider'] ?? '' ), array( 'openai', 'anthropic' ), true ) ? (string) $value['failover_provider'] : '',
			'image_generation_enabled' => ! empty( $value['image_generation_enabled'] ),
			'image_provider'           => 'openai',
			'image_model'              => $image_model,
			'image_size'               => $image_size,
			'image_quality'            => $image_quality,
			'provider_privacy_urls'    => $privacy_urls,
			'require_privacy_acknowledgement' => ! empty( $value['require_privacy_acknowledgement'] ),
			'global_instruction'       => $instruction,
			'apply_mode'               => $apply_mode,
			'include_selection'        => ! empty( $value['include_selection'] ),
			'history_message_limit'    => $this->bounded_scalar( $value, 'history_message_limit', 0, 30, 10 ),
			'history_retention_days'   => $this->retention( $value['history_retention_days'] ?? 30 ),
			'allow_authors'            => ! empty( $value['allow_authors'] ),
			'keyboard_shortcuts'       => ! empty( $value['keyboard_shortcuts'] ),
			'display_quick_actions'    => ! empty( $value['display_quick_actions'] ),
			'prompt_character_limit'   => $this->bounded_scalar( $value, 'prompt_character_limit', 100, 100000, 20000 ),
			'body_character_limit'     => $this->bounded_scalar( $value, 'body_character_limit', 1000, 1000000, 500000 ),
			'global_character_limit'   => 12000,
			'max_top_level_blocks'     => $this->bounded_scalar( $value, 'max_top_level_blocks', 1, 5000, 2000 ),
			'max_operations'           => $this->bounded_scalar( $value, 'max_operations', 1, 100, 50 ),
			'http_timeout'             => $this->bounded_scalar( $value, 'http_timeout', 15, 180, 90 ),
			'retry_count'              => $this->bounded_scalar( $value, 'retry_count', 0, 2, 1 ),
			'requests_per_minute'      => $this->bounded_scalar( $value, 'requests_per_minute', 1, 60, 5 ),
			'daily_request_limit'      => $this->bounded_scalar( $value, 'daily_request_limit', 0, 10000, 0 ),
			'daily_token_budget'       => $this->bounded_scalar( $value, 'daily_token_budget', 0, 100000000, 0 ),
			'store_usage_metrics'      => ! empty( $value['store_usage_metrics'] ),
			'debug_logging'            => ! empty( $value['debug_logging'] ),
			'delete_data_on_uninstall' => ! empty( $value['delete_data_on_uninstall'] ),
		);
	}

	private function bounded_scalar( array $value, string $key, int $min, int $max, int $default ): int {
		return max( $min, min( $max, absint( $value[ $key ] ?? $default ) ) );
	}

	private function bounded_int( array $value, string $parent, string $key, int $min, int $max, int $default ): int {
		return max( $min, min( $max, absint( $value[ $parent ][ $key ] ?? $default ) ) );
	}

	private function retention( mixed $value ): int {
		$value = (int) $value;
		return in_array( $value, array( -1, 0, 7, 30, 90 ), true ) ? $value : 30;
	}
}
