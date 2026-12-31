<?php
/**
 * Bridge to the WordPress AI Client (WordPress 7.0+).
 *
 * On WordPress 7.0 and newer the optional Grok tools send their requests
 * through wp_ai_client_prompt(). The xAI provider comes from a dedicated
 * provider plugin when one is installed; otherwise the plugin registers its
 * own small provider (see XaiProvider). The API key stays the one saved in
 * this plugin's settings.
 *
 * @package FflSotCheckout
 */

namespace FflSotCheckout\Grok\AiClient;

use FflSotCheckout\Settings;
use WordPress\AiClient\AiClient;
use WordPress\AiClient\Providers\Http\DTO\ApiKeyRequestAuthentication;
use WordPress\AiClient\Providers\Http\DTO\RequestOptions;

defined( 'ABSPATH' ) || exit;

/**
 * AI Client integration.
 */
final class AiBridge {

	private static bool $registered = false;

	/** Whether this WordPress has the AI Client (WordPress 7.0+). */
	public static function supported(): bool {
		return function_exists( 'wp_ai_client_prompt' )
			&& class_exists( AiClient::class )
			&& class_exists( '\WordPress\AiClient\Providers\ApiBasedImplementation\AbstractApiProvider' );
	}

	/** Register the bundled xAI provider unless another xAI provider is present. */
	public static function init(): void {
		if ( ! self::supported() ) {
			return;
		}
		add_action( 'init', array( __CLASS__, 'register' ), 5 );
		add_action( 'init', array( __CLASS__, 'authenticate' ), 21 );
	}

	public static function register(): void {
		try {
			$registry = AiClient::defaultRegistry();
			if ( ! $registry->hasProvider( XaiProvider::ID ) ) {
				$registry->registerProvider( XaiProvider::class );
				self::$registered = true;
			}
		} catch ( \Throwable $e ) {
			self::$registered = false;
		}
	}

	/** Give the xAI provider the key saved in this plugin's settings, if any. */
	public static function authenticate(): void {
		$key = Settings::api_key();
		if ( '' === $key ) {
			return;
		}
		try {
			$registry = AiClient::defaultRegistry();
			if ( $registry->hasProvider( XaiProvider::ID ) ) {
				$registry->setProviderRequestAuthentication( XaiProvider::ID, new ApiKeyRequestAuthentication( $key ) );
			}
		} catch ( \Throwable $e ) {
			unset( $e );
		}
	}

	/** Key the provider can use: the plugin setting, or a Connectors key for xAI. */
	public static function key(): string {
		$key = Settings::api_key();
		if ( '' !== $key ) {
			return $key;
		}
		$connector = get_option( 'connectors_ai_xai_api_key', '' );
		return is_string( $connector ) ? $connector : '';
	}

	/** Whether the bundled provider was registered by this plugin. */
	public static function bundled(): bool {
		return self::$registered;
	}

	/**
	 * Send one prompt through the AI Client.
	 *
	 * @return array{ok:bool,text:string,error:string,model:string}
	 */
	public static function respond( string $instructions, string $input, string $model, int $max_tokens ): array {
		$fail = static fn( string $e ): array => array(
			'ok'    => false,
			'text'  => '',
			'error' => $e,
			'model' => '',
		);
		try {
			self::authenticate();
			$options = new RequestOptions();
			$options->setTimeout( 60.0 );
			$registry = AiClient::defaultRegistry();
			if ( ! $registry->hasProvider( XaiProvider::ID ) ) {
				return $fail( __( 'No AI provider for Grok is available.', 'ffl-sot-checkout' ) );
			}
			// An explicit model instance: no model-list request is made.
			$builder = wp_ai_client_prompt( $input )
				->using_model( $registry->getProviderModel( XaiProvider::ID, $model ) )
				->using_system_instruction( $instructions )
				->using_max_tokens( $max_tokens )
				->using_request_options( $options );
			$result  = $builder->generate_text_result();
			if ( is_wp_error( $result ) ) {
				return $fail( $result->get_error_message() );
			}
			$text = (string) $result->toText();
			if ( '' === trim( $text ) ) {
				return $fail( __( 'The model returned no text.', 'ffl-sot-checkout' ) );
			}
			$used = $result->getModelMetadata() ? (string) $result->getModelMetadata()->getId() : $model;
			return array(
				'ok'    => true,
				'text'  => $text,
				'error' => '',
				'model' => $used,
			);
		} catch ( \Throwable $e ) {
			return $fail( $e->getMessage() );
		}
	}
}
