<?php
namespace Opencart\Catalog\Controller\Extension\OcnPromotions\Module;

use Opencart\System\Engine\Action;

class Promotions extends \Opencart\System\Engine\Controller {
	private const ROUTE = 'extension/ocn_promotions/module/promotions';

	public function index(array $setting = []): string {
		$id = (int)($setting['module_id'] ?? 0);

		// The page may use a layout containing this very instance.
		if (!$id || (($this->request->get['route'] ?? '') === self::ROUTE . '.info' && $id === $this->pageId())) {
			return '';
		}

		$data = $this->promotion($id, false);

		return $data ? $this->load->view(self::ROUTE, $data) : '';
	}

	public function info(): ?Action {
		$data = $this->promotion($this->pageId(), true);

		if (!$data) {
			return new Action('error/not_found');
		}

		$this->document->setTitle(htmlspecialchars($data['title'], ENT_QUOTES, 'UTF-8'));
		$this->document->addLink($data['href'], 'canonical');

		$data['breadcrumbs'] = [
			[
				'text' => $this->language->get('text_home'),
				'href' => $this->url->link('common/home', ['language' => $this->config->get('config_language')])
			],
			['text' => $data['title'], 'href' => $data['href']]
		];

		foreach (['column_left', 'column_right', 'content_top', 'content_bottom', 'footer', 'header'] as $part) {
			$data[$part] = $this->load->controller('common/' . $part);
		}

		$this->response->setOutput($this->load->view(self::ROUTE . '_info', $data));

		return null;
	}

	private function pageId(): int {
		return (int)filter_var($this->request->get['module_id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
	}

	private function promotion(int $id, bool $cards): array {
		$this->load->model(self::ROUTE);
		$model = $this->model_extension_ocn_promotions_module_promotions;
		$setting = $model->getPromotion($id);

		if (!$setting) {
			return [];
		}

		$offers = $model->getOffers($setting['product_ids']);

		if (!$offers) {
			return [];
		}

		$this->document->addStyle('extension/ocn_promotions/catalog/view/stylesheet/promotions.css');
		$this->load->language(self::ROUTE, 'ocn_promotions');
		$data = [
			'module_id' => $id,
			'title'     => $setting['title'],
			'terms'     => $setting['terms'],
			'image'     => $this->image($setting['image'] ?? ''),
			'href'      => $this->url->link(self::ROUTE . '.info', ['language' => $this->config->get('config_language'), 'module_id' => $id]),
			'products'  => [],
			'count'     => count($offers)
		];

		foreach (['text_promotions', 'text_view', 'text_from', 'text_until', 'text_products', 'text_terms', 'text_active'] as $key) {
			$data[$key] = $this->language->get('ocn_promotions_' . $key);
		}

		foreach (['date_start', 'date_end'] as $key) {
			$data[$key] = empty($setting[$key]) ? '' : date($this->language->get('date_format_short'), strtotime($setting[$key]));
		}

		if ($data['date_start'] && $data['date_end']) {
			$data['text_dates'] = $data['date_start'] . ' – ' . $data['date_end'];
		} elseif ($data['date_start']) {
			$data['text_dates'] = $data['text_from'] . ' ' . $data['date_start'];
		} elseif ($data['date_end']) {
			$data['text_dates'] = $data['text_until'] . ' ' . $data['date_end'];
		} else {
			$data['text_dates'] = $data['text_active'];
		}

		if ($cards) {
			$this->load->model('tool/image');
		}

		$visible = $this->customer->isLogged() || !$this->config->get('config_customer_price');
		$tax = (bool)$this->config->get('config_tax');
		$currency = $this->session->data['currency'];
		$maximum = 0;

		foreach ($offers as $product) {
			$price = $special = $ex_tax = false;

			if ($visible) {
				$base = $this->tax->calculate($product['price'], $product['tax_class_id'], $tax);
				$offer = $this->tax->calculate($product['special'], $product['tax_class_id'], $tax);
				if ($cards) {
					$price = $this->currency->format($base, $currency);
					$special = $this->currency->format($offer, $currency);
					$ex_tax = $tax ? $this->currency->format($product['special'], $currency) : false;
				}

				$percent = $base > 0 ? (int)round(100 * ($base - $offer) / $base) : 0;

				if ($percent < 100) {
					$maximum = max($maximum, $percent);
				}
			}

			if (!$cards) {
				continue;
			}

			$description = trim(strip_tags(html_entity_decode($product['description'], ENT_QUOTES, 'UTF-8')));
			$length = (int)$this->config->get('config_product_description_length');

			if (oc_strlen($description) > $length) {
				$description = oc_substr($description, 0, $length) . '..';
			}

			$image = $product['image'] && is_file(DIR_IMAGE . html_entity_decode($product['image'], ENT_QUOTES, 'UTF-8')) ? $product['image'] : 'placeholder.png';
			$data['products'][] = $this->load->controller('product/thumb', [
				'thumb'       => $this->model_tool_image->resize($image, $this->config->get('config_image_product_width'), $this->config->get('config_image_product_height')),
				'description' => $description,
				'price'       => $price,
				'special'     => $special,
				'tax'         => $ex_tax,
				'minimum'     => max(1, (int)$product['minimum']),
				'href'        => $this->url->link('product/product', ['language' => $this->config->get('config_language'), 'product_id' => $product['product_id']])
			] + $product);
		}

		$data['text_discount'] = $maximum ? sprintf($this->language->get('ocn_promotions_text_discount'), $maximum) : '';

		return $data;
	}

	private function image(string $path): string {
		if (!str_starts_with($path, 'catalog/') || in_array('..', explode('/', $path), true) || str_contains($path, '\\')
			|| str_contains($path, "\0") || !preg_match('/\.(?:jpe?g|png|webp|gif)$/iD', $path)) {
			return '';
		}

		$root = realpath(DIR_IMAGE . 'catalog');
		$file = realpath(DIR_IMAGE . $path);

		if (!$file || !$root || !str_starts_with($file, $root . DIRECTORY_SEPARATOR) || !is_file($file)) {
			return '';
		}

		return $this->config->get('config_url') . 'image/' . implode('/', array_map('rawurlencode', explode('/', $path)));
	}
}
