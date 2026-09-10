<?php
/**
 * AI provider registry.
 *
 * @package AIPostEditorChat
 */

declare(strict_types=1);

namespace AIPostEditorChat\AI;

use InvalidArgumentException;

final class ProviderRegistry {
	/**
	 * Registered provider adapters.
	 *
	 * @var array<string, ProviderInterface>
	 */
	private array $providers = array();

	public function register( ProviderInterface $provider ): void {
		$this->providers[ $provider->id() ] = $provider;
	}

	public function get( string $id ): ProviderInterface {
		if ( ! isset( $this->providers[ $id ] ) ) {
			throw new InvalidArgumentException( 'Unknown AI provider.' );
		}
		return $this->providers[ $id ];
	}

	public function all(): array {
		return $this->providers;
	}
}
