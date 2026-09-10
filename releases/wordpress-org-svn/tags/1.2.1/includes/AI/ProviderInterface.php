<?php
/**
 * Provider-neutral AI contract.
 *
 * @package AIPostEditorChat
 */

declare(strict_types=1);

namespace AIPostEditorChat\AI;

use WP_Error;

interface ProviderInterface {
	public function id(): string;

	public function test_connection( array $config ): array|WP_Error;

	public function list_models( array $config ): array|WP_Error;

	public function supports_structured_output( string $model ): bool;

	public function supports_image_generation( string $model ): bool;

	public function generate( array $request, array $config ): array|WP_Error;

	public function generate_image( string $prompt, array $config ): array|WP_Error;
}
