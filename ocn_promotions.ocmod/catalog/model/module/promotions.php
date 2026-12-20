<?php
namespace Opencart\Catalog\Model\Extension\OcnPromotions\Module;

class Promotions extends \Opencart\System\Engine\Model {
	/** A public URL must identify an installed promotions instance, not an arbitrary layout module. */
	public function getPromotion(int $id): array {
		if ($id < 1) {
			return [];
		}

		$query = $this->db->query("SELECT m.setting FROM `" . DB_PREFIX . "module` m
			INNER JOIN `" . DB_PREFIX . "extension` e ON e.extension = 'ocn_promotions' AND e.type = 'module' AND e.code = 'promotions'
			WHERE m.module_id = " . $id . " AND m.code = 'ocn_promotions.promotions' LIMIT 1");
		$setting = json_decode($query->row['setting'] ?? '', true);

		if (!is_array($setting) || (int)($setting['module_id'] ?? 0) !== $id || empty($setting['status'])) {
			return [];
		}

		$store = filter_var($setting['store_id'] ?? '', FILTER_VALIDATE_INT);

		if ($store !== -1 && $store !== (int)$this->config->get('config_store_id')) {
			return [];
		}

		// Campaign dates include the whole last day in the store's time zone.
		$today = date('Y-m-d');

		foreach (['date_start', 'date_end'] as $field) {
			$date = $setting[$field] ?? '';

			if ($date === '') {
				continue;
			}

			if (!is_string($date) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $parts)
				|| !checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1])
				|| ($field === 'date_start' ? $date > $today : $date < $today)) {
				return [];
			}
		}

		$translations = $setting['description'] ?? [];
		$language = (int)$this->config->get('config_language_id');

		if (!is_array($translations) || !is_array($setting['product_ids'] ?? null)) {
			return [];
		}

		foreach ([$language => $translations[$language] ?? []] + $translations as $translation) {
			$title = trim(html_entity_decode($translation['title'] ?? '', ENT_QUOTES, 'UTF-8'));
			$terms = trim(html_entity_decode($translation['terms'] ?? '', ENT_QUOTES, 'UTF-8'));

			if ($title !== '' && $terms !== '') {
				return ['title' => $title, 'terms' => $terms] + $setting;
			}
		}

		return [];
	}

	/** Keep the editor's order. getProduct resolves P, S and fixed specials for this customer group. */
	public function getOffers(array $ids): array {
		$this->load->model('catalog/product');
		$offers = [];

		foreach ($ids as $value) {
			$id = filter_var($value, FILTER_VALIDATE_INT);

			if ($id < 1 || isset($offers[$id])) {
				continue;
			}

			$product = $this->model_catalog_product->getProduct($id);

			if ($product && (float)$product['special'] > 0 && (float)$product['special'] < (float)$product['price']
				&& (int)$product['quantity'] >= max(1, (int)$product['minimum'])) {
				$offers[$id] = $product;
			}
		}

		if (!$offers) {
			return [];
		}

		// The cart chooses one rule across regular and special prices. Check the
		// minimum purchase, including higher quantity tiers. Reject ambiguous ties.
		$query = $this->db->query("SELECT p.product_id, (
			SELECT CASE WHEN d.special = 0 THEN NULL
				WHEN d.type = 'P' THEN p.price - p.price * (d.price / 100)
				WHEN d.type = 'S' THEN p.price - d.price
				WHEN d.type = 'F' THEN d.price END
			FROM `" . DB_PREFIX . "product_discount` d
			WHERE d.product_id = p.product_id AND d.customer_group_id = " . (int)$this->config->get('config_customer_group_id') . "
				AND d.quantity <= GREATEST(1, p.minimum)
				AND (d.date_start = '0000-00-00' OR d.date_start < NOW())
				AND (d.date_end = '0000-00-00' OR d.date_end > NOW())
			ORDER BY d.quantity DESC, d.priority ASC, d.price ASC, d.special ASC LIMIT 1
		) AS cart_price FROM `" . DB_PREFIX . "product` p WHERE p.product_id IN (" . implode(',', array_keys($offers)) . ")");

		$prices = array_column($query->rows, 'cart_price', 'product_id');

		foreach ($offers as $id => $product) {
			if (!isset($prices[$id]) || (float)$prices[$id] !== (float)$product['special']) {
				unset($offers[$id]);
			}
		}

		return $offers;
	}
}
