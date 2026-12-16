<?php

namespace WP_Ultimo\Managers;

use WP_UnitTestCase;

class Field_Templates_Manager_Test extends WP_UnitTestCase {

	private int $blog_id;

	public function set_up() {

		parent::set_up();

		wp_set_current_user(0);
		wu_save_setting('allow_own_site_as_template', true);

		$this->blog_id = self::factory()->blog->create(['title' => 'Private Customer Site']);

		add_filter('wp_doing_ajax', '__return_true');
		add_filter('wp_die_ajax_handler', [$this, 'die_handler']);
	}

	public function tear_down() {

		$_REQUEST = [];

		parent::tear_down();
	}

	public function die_handler() {

		return static function () {
			throw new \WPDieException('ajax');
		};
	}

	private function request_template(string $template): array {

		$_REQUEST['template']   = 'template_selection/' . $template;
		$_REQUEST['attributes'] = [
			'name'           => 'template_id',
			'cols'           => 3,
			'sites'          => [(string) $this->blog_id],
			'customer_sites' => [(string) $this->blog_id],
		];

		ob_start();

		try {
			Field_Templates_Manager::get_instance()->serve_field_template();
		} catch (\WPDieException $e) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- wp_send_json_* ends the request.
		}

		return json_decode(ob_get_clean(), true);
	}

	public function template_provider(): array {

		return [['clean'], ['minimal'], ['legacy']];
	}

	/**
	 * @dataProvider template_provider
	 */
	public function test_visitor_cannot_list_a_site_as_their_own(string $template) {

		$response = $this->request_template($template);

		$this->assertTrue($response['success']);
		$this->assertStringNotContainsString('Private Customer Site', $response['data']['html']);
		$this->assertFalse($response['data']['has_choices']);
	}

	/**
	 * @dataProvider template_provider
	 */
	public function test_customer_still_sees_their_own_site(string $template) {

		$user_id  = self::factory()->user->create();
		$customer = wu_create_customer(['user_id' => $user_id]);

		update_site_meta($this->blog_id, 'wu_customer_id', $customer->get_id());
		wp_set_current_user($user_id);

		$response = $this->request_template($template);

		$this->assertStringContainsString('Private Customer Site', $response['data']['html']);
	}
}
