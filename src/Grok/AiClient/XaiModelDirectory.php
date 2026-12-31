<?php
/**
 * Model directory for the bundled xAI provider.
 *
 * The model is always chosen explicitly from the plugin settings, so metadata
 * is built locally for that model id and the provider's model list is never
 * fetched.
 *
 * @package FflSotCheckout
 */

namespace FflSotCheckout\Grok\AiClient;

use WordPress\AiClient\Providers\Http\DTO\Request;
use WordPress\AiClient\Providers\Http\DTO\Response;
use WordPress\AiClient\Providers\Http\Enums\HttpMethodEnum;
use WordPress\AiClient\Providers\Models\DTO\ModelMetadata;
use WordPress\AiClient\Providers\Models\DTO\SupportedOption;
use WordPress\AiClient\Providers\Models\Enums\CapabilityEnum;
use WordPress\AiClient\Providers\Models\Enums\OptionEnum;
use WordPress\AiClient\Providers\OpenAiCompatibleImplementation\AbstractOpenAiCompatibleModelMetadataDirectory;
use WordPress\AiClient\Messages\Enums\ModalityEnum;

defined( 'ABSPATH' ) || exit;

/**
 * Local metadata for explicitly named models.
 */
class XaiModelDirectory extends AbstractOpenAiCompatibleModelMetadataDirectory {

	protected function createRequest( HttpMethodEnum $method, string $path, array $headers = [], $data = null ): Request {
		return new Request( $method, XaiProvider::url( $path ), $headers, $data );
	}

	/**
	 * @param list<string> $model_ids Model ids.
	 * @return array<string, ModelMetadata>
	 */
	protected function createModelMetadataForExplicitModelIds( array $model_ids ): array {
		$out = array();
		foreach ( $model_ids as $id ) {
			if ( ! is_string( $id ) || '' === $id ) {
				continue;
			}
			$out[ $id ] = new ModelMetadata(
				$id,
				$id,
				array( CapabilityEnum::textGeneration(), CapabilityEnum::chatHistory() ),
				array(
					new SupportedOption( OptionEnum::systemInstruction() ),
					new SupportedOption( OptionEnum::maxTokens() ),
					new SupportedOption( OptionEnum::temperature() ),
					new SupportedOption( OptionEnum::inputModalities(), array( array( ModalityEnum::text() ) ) ),
					new SupportedOption( OptionEnum::outputModalities(), array( array( ModalityEnum::text() ) ) ),
				)
			);
		}
		return $out;
	}

	protected function parseResponseToModelMetadataList( Response $response ): array {
		$data = $response->getData();
		$ids  = array();
		if ( is_array( $data ) && isset( $data['data'] ) && is_array( $data['data'] ) ) {
			foreach ( $data['data'] as $m ) {
				if ( is_array( $m ) && isset( $m['id'] ) && is_string( $m['id'] ) ) {
					$ids[] = $m['id'];
				}
			}
		}
		return array_values( $this->createModelMetadataForExplicitModelIds( $ids ) );
	}
}
