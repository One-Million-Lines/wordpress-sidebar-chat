<?php
/**
 * Shared strict response schema.
 *
 * @package AIPostEditorChat
 */

declare(strict_types=1);

namespace AIPostEditorChat\AI;

final class ResponseSchema {
	public static function get(): array {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => array( 'schema_version', 'assistant_message', 'change_summary', 'change_title', 'new_title', 'edit_mode', 'full_content', 'operations', 'warnings' ),
			'properties'           => array(
				'schema_version'    => array(
					'type' => 'string',
					'enum' => array( '1.0' ),
				),
				'assistant_message' => array(
					'type'      => 'string',
					'maxLength' => 20000,
				),
				'change_summary'    => array(
					'type'      => 'string',
					'maxLength' => 5000,
				),
				'change_title'      => array( 'type' => 'boolean' ),
				'new_title'         => array(
					'type'      => 'string',
					'maxLength' => 1000,
				),
				'edit_mode'         => array(
					'type' => 'string',
					'enum' => array( 'none', 'patch', 'replace_all' ),
				),
				'full_content'      => array(
					'type'      => 'string',
					'maxLength' => 500000,
				),
				'operations'        => array(
					'type'     => 'array',
					'maxItems' => 50,
					'items'    => array(
						'type'                 => 'object',
						'additionalProperties' => false,
						'required'             => array( 'type', 'target_ref', 'content' ),
						'properties'           => array(
							'type'       => array(
								'type' => 'string',
								'enum' => array( 'replace_block', 'insert_before', 'insert_after', 'delete_block' ),
							),
							'target_ref' => array(
								'type'    => 'string',
								'pattern' => '^b[0-9]{3,4}$',
							),
							'content'    => array(
								'type'      => 'string',
								'maxLength' => 500000,
							),
						),
					),
				),
				'warnings'          => array(
					'type'     => 'array',
					'maxItems' => 20,
					'items'    => array(
						'type'      => 'string',
						'maxLength' => 2000,
					),
				),
			),
		);
	}
}
