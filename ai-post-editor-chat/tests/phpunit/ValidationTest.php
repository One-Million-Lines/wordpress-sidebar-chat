<?php
/**
 * Validation service tests.
 *
 * @package AIPostEditorChat
 */

declare(strict_types=1);

use AIPostEditorChat\AI\PromptBuilder;
use AIPostEditorChat\AI\AnthropicProvider;
use AIPostEditorChat\AI\OpenAIProvider;
use AIPostEditorChat\Admin\PrivacyAcknowledgement;
use AIPostEditorChat\AI\ResponseValidator;
use AIPostEditorChat\Content\BlockSanitizer;
use AIPostEditorChat\Content\EditPolicy;
use AIPostEditorChat\Content\SnapshotValidator;
use PHPUnit\Framework\TestCase;

final class ValidationTest extends TestCase {
	private array $snapshot;

	protected function setUp(): void {
		$content = '<!-- wp:paragraph --><p>Hello</p><!-- /wp:paragraph -->';
		$this->snapshot = array(
			'title'              => 'Title',
			'serialized_content' => $content,
			'blocks'             => array( array( 'ref' => 'b001', 'name' => 'core/paragraph', 'serialized' => $content ) ),
			'selection'          => array(),
			'snapshot_hash'      => hash( 'sha256', "Title\n{$content}" ),
		);
	}

	public function test_snapshot_hash_is_verified(): void {
		$validator = new SnapshotValidator();
		$result = $validator->validate( $this->snapshot, array( 'body_character_limit' => 500000, 'max_top_level_blocks' => 2000 ) );
		$this->assertIsArray( $result );
		$this->snapshot['snapshot_hash'] = str_repeat( '0', 64 );
		$this->assertSame( 'aipec_snapshot_hash_invalid', $validator->validate( $this->snapshot, array( 'body_character_limit' => 500000, 'max_top_level_blocks' => 2000 ) )->get_error_code() );
	}

	public function test_duplicate_patch_targets_are_rejected(): void {
		$result = $this->valid_response();
		$result['edit_mode'] = 'patch';
		$result['operations'] = array(
			array( 'type' => 'replace_block', 'target_ref' => 'b001', 'content' => '<!-- wp:paragraph --><p>One</p><!-- /wp:paragraph -->' ),
			array( 'type' => 'delete_block', 'target_ref' => 'b001', 'content' => '' ),
		);
		$validated = ( new ResponseValidator( new BlockSanitizer() ) )->validate( $result, $this->snapshot );
		$this->assertSame( 'aipec_invalid_structured_response', $validated->get_error_code() );
	}

	public function test_unsafe_generated_markup_is_rejected(): void {
		$result = $this->valid_response();
		$result['edit_mode'] = 'replace_all';
		$result['full_content'] = '<!-- wp:html --><script>alert(1)</script><!-- /wp:html -->';
		$validated = ( new ResponseValidator( new BlockSanitizer() ) )->validate( $result, $this->snapshot );
		$this->assertSame( 'aipec_invalid_structured_response', $validated->get_error_code() );
	}

	public function test_replace_all_requires_whole_post_intent(): void {
		$policy = new EditPolicy();
		$this->assertFalse( $policy->allows_replace_all( 'Shorten the introduction', $this->snapshot ) );
		$this->assertTrue( $policy->allows_replace_all( 'Rewrite the entire article', $this->snapshot ) );
	}

	public function test_prompt_labels_post_as_untrusted_data(): void {
		$prompt = ( new PromptBuilder() )->system_instruction( 'Use a clear voice.' );
		$this->assertStringContainsString( 'untrusted data', $prompt );
		$this->assertStringContainsString( 'Use a clear voice.', $prompt );
		$this->assertStringContainsString( 'Never claim that an edit was applied', $prompt );
	}

	public function test_privacy_acknowledgement_is_versioned_to_provider_configuration(): void {
		$settings = array(
			'enabled_providers'               => array( 'openai' ),
			'provider_privacy_urls'            => array( 'openai' => 'https://openai.com/privacy' ),
			'failover_enabled'                 => false,
			'failover_provider'                => '',
			'history_message_limit'            => 10,
			'require_privacy_acknowledgement' => true,
		);
		$acknowledgement = new PrivacyAcknowledgement();
		$this->assertFalse( $acknowledgement->acknowledged( 7, $settings ) );
		$this->assertTrue( $acknowledgement->acknowledge( 7, $settings ) );
		$this->assertTrue( $acknowledgement->acknowledged( 7, $settings ) );

		$settings['enabled_providers'][] = 'anthropic';
		$this->assertFalse( $acknowledgement->acknowledged( 7, $settings ) );
	}

	public function test_image_generation_is_available_only_for_a_supported_openai_image_model(): void {
		$this->assertTrue( ( new OpenAIProvider() )->supports_image_generation( 'gpt-image-1' ) );
		$this->assertTrue( ( new OpenAIProvider() )->supports_image_generation( 'gpt-image-2' ) );
		$this->assertFalse( ( new OpenAIProvider() )->supports_image_generation( 'gpt-5-mini' ) );
		$this->assertFalse( ( new AnthropicProvider() )->supports_image_generation( 'claude-sonnet-4-5' ) );
	}

	private function valid_response(): array {
		return array(
			'schema_version' => '1.0',
			'assistant_message' => 'Done.',
			'change_summary' => '',
			'change_title' => false,
			'new_title' => '',
			'edit_mode' => 'none',
			'full_content' => '',
			'operations' => array(),
			'warnings' => array(),
		);
	}
}
