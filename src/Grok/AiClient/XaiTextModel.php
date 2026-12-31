<?php
/**
 * Text generation model for the bundled xAI provider (OpenAI-compatible chat completions).
 *
 * @package FflSotCheckout
 */

namespace FflSotCheckout\Grok\AiClient;

use WordPress\AiClient\Providers\Http\DTO\Request;
use WordPress\AiClient\Providers\Http\Enums\HttpMethodEnum;
use WordPress\AiClient\Providers\OpenAiCompatibleImplementation\AbstractOpenAiCompatibleTextGenerationModel;

defined( 'ABSPATH' ) || exit;

/**
 * Chat completions model.
 */
class XaiTextModel extends AbstractOpenAiCompatibleTextGenerationModel {

	protected function createRequest( HttpMethodEnum $method, string $path, array $headers = [], $data = null ): Request {
		return new Request( $method, XaiProvider::url( $path ), $headers, $data, $this->getRequestOptions() );
	}
}
