<?php
/**
 * Availability of the bundled xAI provider: configured when an API key is set.
 *
 * No network call is made to decide availability.
 *
 * @package FflSotCheckout
 */

namespace FflSotCheckout\Grok\AiClient;

use WordPress\AiClient\Providers\Contracts\ProviderAvailabilityInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Key-based availability.
 */
class XaiAvailability implements ProviderAvailabilityInterface {

	public function isConfigured(): bool {
		return '' !== AiBridge::key();
	}
}
