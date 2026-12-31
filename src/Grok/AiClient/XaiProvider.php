<?php
/**
 * xAI (Grok) provider for the WordPress AI Client.
 *
 * WordPress 7.0 ships the AI Client and a Connectors screen, but no xAI
 * provider, and there is no official xAI provider plugin on WordPress.org.
 * This small provider lets the plugin's optional Grok tools send requests
 * through wp_ai_client_prompt() instead of calling the API directly. It is
 * only registered when no other xAI provider is registered, so a dedicated
 * provider plugin always wins.
 *
 * Only loaded on WordPress 7.0+ where the AI Client classes exist.
 *
 * @package FflSotCheckout
 */

namespace FflSotCheckout\Grok\AiClient;

use WordPress\AiClient\Common\Exception\RuntimeException;
use WordPress\AiClient\Providers\ApiBasedImplementation\AbstractApiProvider;
use WordPress\AiClient\Providers\Contracts\ModelMetadataDirectoryInterface;
use WordPress\AiClient\Providers\Contracts\ProviderAvailabilityInterface;
use WordPress\AiClient\Providers\DTO\ProviderMetadata;
use WordPress\AiClient\Providers\Enums\ProviderTypeEnum;
use WordPress\AiClient\Providers\Http\Enums\RequestAuthenticationMethod;
use WordPress\AiClient\Providers\Models\Contracts\ModelInterface;
use WordPress\AiClient\Providers\Models\DTO\ModelMetadata;

defined( 'ABSPATH' ) || exit;

/**
 * Provider registered under the id "xai".
 */
class XaiProvider extends AbstractApiProvider {

	public const ID = 'xai';

	/** Base URL from src/Grok/provider.json, filterable. */
	protected static function baseUrl(): string {
		$url = '';
		$raw = is_readable( __DIR__ . '/../provider.json' ) ? file_get_contents( __DIR__ . '/../provider.json' ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local plugin file.
		$cfg = is_string( $raw ) ? json_decode( $raw, true ) : null;
		if ( is_array( $cfg ) && isset( $cfg['base_url'] ) && is_string( $cfg['base_url'] ) ) {
			$url = $cfg['base_url'];
		}
		/**
		 * Filters the xAI API base URL used by the bundled AI Client provider.
		 *
		 * @param string $url Base URL, e.g. the value in src/Grok/provider.json.
		 */
		$url = (string) apply_filters( 'ffl_sot_grok_api_base', $url );
		return untrailingslashit( esc_url_raw( $url ) );
	}

	protected static function createModel( ModelMetadata $model_metadata, ProviderMetadata $provider_metadata ): ModelInterface {
		foreach ( $model_metadata->getSupportedCapabilities() as $capability ) {
			if ( $capability->isTextGeneration() ) {
				return new XaiTextModel( $model_metadata, $provider_metadata );
			}
		}
		throw new RuntimeException( 'Unsupported model capabilities.' );
	}

	protected static function createProviderMetadata(): ProviderMetadata {
		return new ProviderMetadata(
			self::ID,
			'xAI',
			ProviderTypeEnum::cloud(),
			'https://console.x.ai/',
			RequestAuthenticationMethod::apiKey()
		);
	}

	protected static function createProviderAvailability(): ProviderAvailabilityInterface {
		return new XaiAvailability();
	}

	protected static function createModelMetadataDirectory(): ModelMetadataDirectoryInterface {
		return new XaiModelDirectory();
	}
}
