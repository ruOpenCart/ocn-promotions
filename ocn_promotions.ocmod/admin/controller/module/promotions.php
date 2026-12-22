<?php
namespace Opencart\Admin\Controller\Extension\OcnPromotions\Module;

class Promotions extends \Opencart\System\Engine\Controller {
	private const ROUTE = 'extension/ocn_promotions/module/promotions';
	private const MODULE = 'ocn_promotions.promotions';
	private const HISTORY = ['type' => 'module', 'code' => self::MODULE];

	public function install(): void {
		if ($this->user->hasPermission('modify', 'extension/module')) {
			$this->load->model('extension/ocn_promotions/kit/setup');
			$this->model_extension_ocn_promotions_kit_setup->install();
		}
	}

	public function uninstall(): void {
		if ($this->user->hasPermission('modify', 'extension/module')) {
			$this->load->model('extension/ocn_promotions/kit/setup');
			$this->model_extension_ocn_promotions_kit_setup->uninstall();
		}
	}

	private function instance(): int {
		$this->load->model('extension/ocn_promotions/promotions');
		$id = filter_var($this->request->get['module_id'] ?? $this->request->post['module_id'] ?? 0, FILTER_VALIDATE_INT);

		if ($id === false || $id < 0 || ($id && !$this->model_extension_ocn_promotions_promotions->owns($id))) {
			return -1;
		}

		return $id;
	}

	public function index(): void {
		$this->load->language(self::ROUTE);
		$this->load->language('extension/ocn_promotions/kit/settings_history');
		$this->document->setTitle($this->language->get('heading_title'));
		$token = 'user_token=' . $this->session->data['user_token'];
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=module');
		$id = $this->instance();

		if ($id < 0) {
			$this->session->data['error'] = $this->language->get('error_instance');
			$this->response->redirect($data['back']);
			return;
		}

		$data['can_modify'] = $this->user->hasPermission('modify', self::ROUTE);
		if ($data['can_modify']) {
			$this->load->model('extension/ocn_promotions/kit/setup');
			$this->model_extension_ocn_promotions_kit_setup->ensure();
		}

		$this->load->model('setting/module');
		$this->load->model('setting/store');
		$this->load->model('localisation/language');
		$this->load->model('tool/image');
		$setting = $id ? $this->model_setting_module->getModule($id) : [];
		$data['module_id'] = $id;
		$data['saved'] = $id && ($this->session->data['ocn_promotion_saved'] ?? null) === $id;
		unset($this->session->data['ocn_promotion_saved']);
		$data['name'] = $setting['name'] ?? '';
		$data['status'] = $setting['status'] ?? 0;
		$data['date_start'] = $setting['date_start'] ?? '';
		$data['date_end'] = $setting['date_end'] ?? '';
		$data['image'] = $setting['image'] ?? '';
		$data['description'] = $setting['description'] ?? [];
		$data['store_id'] = $setting['store_id'] ?? 0;
		$data['stores'] = [
			['store_id' => -1, 'name' => $this->language->get('text_all_stores')],
			['store_id' => 0, 'name' => $this->config->get('config_name') . ' (' . $this->language->get('text_default') . ')']
		];
		$url = HTTP_CATALOG;
		foreach ($this->model_setting_store->getStores() as $store) {
			$data['stores'][] = $store;
			if ((int)$store['store_id'] === $data['store_id']) {
				$url = $store['url'];
			}
		}

		$model = $this->model_extension_ocn_promotions_promotions;
		$data['languages'] = $this->model_localisation_language->getLanguages();
		$data['info'] = $id ? rtrim($url, '/') . '/index.php?route=' . self::ROUTE . '.info&module_id=' . $id . '&language=' . rawurlencode($model->languageCode($data['store_id'])) : '';
		$data['placeholder'] = HTTP_CATALOG . 'extension/ocn_promotions/catalog/view/image/ticket.svg';
		$data['thumb'] = $data['image'] && $model->validImage($data['image']) ? $this->model_tool_image->resize($data['image'], 240, 135) : $data['placeholder'];
		$data['product_ids'] = $setting['product_ids'] ?? [];
		$data['products'] = $model->products($data['product_ids']);
		$data['autocomplete'] = $this->url->link('catalog/product.autocomplete', $token);
		$query = $token . ($id ? '&module_id=' . $id : '');
		$data['save'] = $this->url->link(self::ROUTE . '.save', $query);
		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('text_extension'), 'href' => $data['back']],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link(self::ROUTE, $query)]
		];

		$this->load->model('extension/ocn_promotions/kit/version');
		$data['version_panel'] = $this->model_extension_ocn_promotions_kit_version->panel(self::ROUTE);
		$data['history_url'] = $this->url->link(self::ROUTE . '.settingsHistory', $token);
		$view = dirname(__DIR__, 2) . '/view/';
		foreach (['kit/settings-history', 'promotions'] as $file) {
			$this->document->addStyle('../extension/ocn_promotions/admin/view/stylesheet/' . $file . '.css?v=' . filemtime($view . 'stylesheet/' . $file . '.css'));
		}
		$data['history_revision'] = filemtime($view . 'javascript/kit/settings-history.js');
		$data['editor_revision'] = filemtime($view . 'javascript/promotions.js');

		$data['ocn_notice'] = (require DIR_EXTENSION . 'ocn_promotions/system/library/kit/notice.php')((string)$this->config->get('config_language_admin'));
		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');
		$this->response->setOutput($this->load->view(self::ROUTE, $data));
	}

	public function release(): void {
		$this->load->model('extension/ocn_promotions/kit/version');
		$this->model_extension_ocn_promotions_kit_version->endpoint(self::ROUTE);
	}

	public function settingsHistory(): void {
		$this->load->language(self::ROUTE);
		$this->load->model('extension/ocn_promotions/kit/settings_history');
		$this->model_extension_ocn_promotions_kit_settings_history->handle('promotions', self::HISTORY + [
			'validate' => function (array $data, int $id): array {
				[$settings, $errors] = $this->validate($data, $id);
				if (!$errors && $settings != $data) {
					$errors[] = $this->language->get('error_instance');
				}
				return $errors;
			}
		]);
	}

	public function save(): void {
		$this->load->language(self::ROUTE);
		$this->response->addHeader('Content-Type: application/json');
		if ($this->request->server['REQUEST_METHOD'] !== 'POST' || !$this->user->hasPermission('modify', self::ROUTE)) {
			$this->response->setOutput(json_encode(['error' => ['warning' => $this->language->get('error_permission')]]));
			return;
		}

		$id = $this->instance();
		$post = $this->request->post;
		if ($id < 0 || (isset($post['module_id']) && filter_var($post['module_id'], FILTER_VALIDATE_INT) !== $id)) {
			$this->response->setOutput(json_encode(['error' => ['warning' => $this->language->get('error_instance')]]));
			return;
		}
		if (is_string($post['image'] ?? null)) {
			$post['image'] = html_entity_decode($post['image'], ENT_QUOTES, 'UTF-8');
		}
		[$settings, $errors] = $this->validate($post, $id);
		if ($errors) {
			$this->response->setOutput(json_encode(['error' => $errors]));
			return;
		}

		$this->load->model('setting/module');
		$this->load->model('extension/ocn_promotions/kit/settings_history');
		$history = $this->model_extension_ocn_promotions_kit_settings_history;
		$before = $history->read('promotions', $id, self::HISTORY);
		if (!$id) {
			$id = $this->model_setting_module->addModule(self::MODULE, $settings);
			$settings['module_id'] = $id;
		}
		$this->model_setting_module->editModule($id, $settings);
		$history->record('promotions', $id, $before, self::HISTORY);
		$token = 'user_token=' . $this->session->data['user_token'];
		if (empty($post['close'])) {
			$this->session->data['ocn_promotion_saved'] = $id;
		}
		$this->response->setOutput(json_encode([
			'module_id' => $id,
			'success' => $this->language->get('text_success'),
			'redirect' => !empty($post['close']) ? $this->url->link('marketplace/extension', $token . '&type=module', true)
				: $this->url->link(self::ROUTE, $token . '&module_id=' . $id, true)
		]));
	}

	private function validate(array $input, int $id): array {
		$this->load->model('extension/ocn_promotions/promotions');
		$this->load->model('localisation/language');
		$this->load->model('setting/store');
		$model = $this->model_extension_ocn_promotions_promotions;
		$errors = [];
		$settings = ['module_id' => $id];
		$name = $input['name'] ?? '';
		if (!is_string($name) || !oc_validate_length(trim($name), 3, 64)) {
			$errors['name'] = $this->language->get('error_name');
		} else {
			$settings['name'] = trim($name);
		}
		$status = $input['status'] ?? 0;
		if (!in_array($status, [0, 1, '0', '1'], true)) {
			$errors['status'] = $this->language->get('error_status');
		}
		$settings['status'] = (int)$status;
		$store = filter_var($input['store_id'] ?? 0, FILTER_VALIDATE_INT);
		if ($store === false || $store < -1 || ($store > 0 && !$this->model_setting_store->getStore($store))) {
			$errors['store_id'] = $this->language->get('error_store');
			$store = 0;
		}
		$settings['store_id'] = $store;
		foreach (['date_start', 'date_end'] as $key) {
			$date = $input[$key] ?? '';
			if (!is_string($date) || ($date !== '' && (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])))) {
				$errors[$key] = $this->language->get('error_date');
			}
			$settings[$key] = $date;
		}
		if (!isset($errors['date_start']) && !isset($errors['date_end']) && $settings['date_start'] !== '' && $settings['date_end'] !== '' && $settings['date_end'] < $settings['date_start']) {
			$errors['date_end'] = $this->language->get('error_period');
		}

		$settings['image'] = $input['image'] ?? '';
		if (!is_string($settings['image']) || ($settings['image'] !== '' && !$model->validImage($settings['image']))) {
			$errors['image'] = $this->language->get('error_image');
		}

		$default = $model->languageCode($store);
		$languages = $this->model_localisation_language->getLanguages();
		if (!in_array($default, array_column($languages, 'code'), true)) {
			$default = $this->config->get('config_language_admin');
		}
		$settings['description'] = [];
		foreach ($languages as $lang) {
			$key = (int)$lang['language_id'];
			$row = $input['description'][$key] ?? [];
			$required = $lang['code'] === $default || !empty($row['title']) || !empty($row['terms']);
			foreach (['title' => 120, 'terms' => 5000] as $field => $max) {
				$value = $row[$field] ?? '';
				if (!is_string($value) || !oc_validate_length(html_entity_decode(trim($value), ENT_QUOTES, 'UTF-8'), $required ? 1 : 0, $max)) {
					$errors['description[' . $key . '][' . $field . ']'] = $this->language->get('error_' . $field);
				} else {
					$settings['description'][$key][$field] = trim($value);
				}
			}
		}

		$ids = $input['product_ids'] ?? [];
		$settings['product_ids'] = [];
		if (!is_array($ids) || !$ids || count($ids) > 100) {
			$errors['product_ids'] = $this->language->get('error_products');
		} else {
			foreach ($ids as $value) {
				$product = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
				if (!$product || in_array($product, $settings['product_ids'], true)) {
					$errors['product_ids'] = $this->language->get('error_products');
					break;
				}
				$settings['product_ids'][] = $product;
			}
			if (count($model->products($settings['product_ids'])) !== count($settings['product_ids'])) {
				$errors['product_ids'] = $this->language->get('error_products');
			}
		}

		return [$settings, $errors];
	}
}
