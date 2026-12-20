<?php
namespace Opencart\Admin\Model\Extension\OcnPromotions;

class Promotions extends \Opencart\System\Engine\Model {
	public function owns(int $id): bool {
		return (bool)$this->db->query("SELECT module_id FROM `" . DB_PREFIX . "module` WHERE module_id = " . $id . " AND code = 'ocn_promotions.promotions'")->num_rows;
	}

	public function products(array $ids): array {
		if (!$ids) {
			return [];
		}

		$query = $this->db->query("SELECT p.product_id, p.model, pd.name FROM `" . DB_PREFIX . "product` p
			LEFT JOIN `" . DB_PREFIX . "product_description` pd ON pd.product_id = p.product_id AND pd.language_id = " . (int)$this->config->get('config_language_id') . "
			WHERE p.product_id IN (" . implode(',', array_map('intval', $ids)) . ")");

		return array_column($query->rows, null, 'product_id');
	}

	public function validImage(string $path): bool {
		if (!str_starts_with($path, 'catalog/') || str_contains($path, '\\') || str_contains($path, "\0")
				|| in_array('..', explode('/', $path), true) || !preg_match('/\.(?:png|jpe?g|gif|webp)$/iD', $path)) {
			return false;
		}

		$root = realpath(DIR_IMAGE . 'catalog');
		$file = realpath(DIR_IMAGE . $path);

		return $root && $file && str_starts_with($file, $root . DIRECTORY_SEPARATOR) && is_file($file) && @getimagesize($file);
	}

	/** The storefront language may differ from the language of the admin. */
	public function languageCode(int $store): string {
		if ($store > 0) {
			$this->load->model('setting/setting');
			$code = $this->model_setting_setting->getValue('config_language_catalog', $store);
		}

		return !empty($code) ? $code : (string)$this->config->get('config_language_catalog');
	}
}
