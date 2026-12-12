<?php
class ModelExtensionReportReportBuilder extends Model {
 private $preferencesReady;

 private $reportCompatibility;
 public function getCompatibility() {
  if ($this->reportCompatibility !== null) return $this->reportCompatibility;
  $order = array('order_id','date_added','order_status_id','firstname','lastname','email','telephone','shipping_country','shipping_zone','shipping_city','shipping_postcode','payment_method','shipping_method','ip','total');
  $history = array('order_id','customer_id','order_status_id','date_added','total');
  $product = array('product_id','model','mpn','sku','manufacturer_id');
  $line = array('order_product_id','order_id','product_id','name','model','quantity','price','tax');
  $category = array('product_to_category'=>array('product_id','category_id'),'category'=>array('category_id'),'category_description'=>array('category_id','language_id','name'),'manufacturer'=>array('manufacturer_id','name'));
  $status = array('order_status'=>array('order_status_id','language_id','name'));
  $requirements = array(
   'order_lines'=>array_merge($category,$status,array('order'=>$order,'product'=>$product,'order_product'=>$line,'order_option'=>array('order_option_id','order_product_id','name','value'))),
   'orders'=>array_merge($status,array('order'=>$order)),
   'customers'=>array('customer'=>array('customer_id','firstname','lastname','email','telephone','customer_group_id','date_added','status','newsletter'),'customer_group_description'=>array('customer_group_id','language_id','name'),'order'=>$history),
   'products'=>array_merge($category,$status,array('product'=>array_merge($product,array('quantity','price','status','date_added')),'product_description'=>array('product_id','language_id','name'),'order_product'=>$line,'order'=>array('order_id','date_added','order_status_id')))
  );
  $tables = array('report_builder_saved'=>true);
  foreach ($requirements as $source) foreach ($source as $table=>$columns) $tables[$table]=true;
  $quoted = array(); foreach (array_keys($tables) as $table) $quoted[] = "'" . $this->db->escape(DB_PREFIX . $table) . "'";
  $available=array(); $error='';
  try {
   $rows=$this->db->query("SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name IN (" . implode(',', $quoted) . ")")->rows;
   foreach ($rows as $row) $available[$row['TABLE_NAME']][$row['COLUMN_NAME']]=true;
  } catch (Throwable $exception) { $error='Required report fields could not be checked. Ask the store administrator to check database metadata permissions.'; }
  $runtime=PHP_VERSION_ID>=70400 && extension_loaded('mbstring') && version_compare(VERSION,'3.0.0.0','>=') && version_compare(VERSION,'3.1.0.0','<');
  $saved=isset($available[DB_PREFIX.'report_builder_saved']);
  $result=array('runtime'=>$runtime,'saved_reports'=>$saved,'sources'=>array());
  foreach ($requirements as $key=>$source) {
   $missing=array();foreach ($source as $table=>$columns) foreach ($columns as $column) if (!isset($available[DB_PREFIX.$table][$column])) $missing[]=$table.'.'.$column;
   $message=$error;
   if (!$message && !$runtime) $message='Reports require OpenCart 3.0.x, PHP 7.4 or newer and mbstring. Other platforms need a supported adapter.';
   if (!$message && !$saved) $message='Report setup is incomplete. Ask an administrator to save Report Export settings, then refresh Modifications.';
   if (!$message && $missing) $message='This report needs database fields that are missing: '.implode(', ',array_slice($missing,0,8)).(count($missing)>8?' (and more).':'.').' Ask for a compatible store adapter; existing data has not been changed.';
   $result['sources'][$key]=array('ready'=>!$message,'missing'=>$missing,'message'=>$message);
  }
  return $this->reportCompatibility=$result;
 }

	public function sources() {
		$p = DB_PREFIX;
		$lang = (int)$this->config->get('config_language_id');

		$category = "(SELECT GROUP_CONCAT(DISTINCT cd.name ORDER BY cd.name SEPARATOR ', ') FROM `" . $p . "product_to_category` pc INNER JOIN `" . $p . "category` c ON (c.category_id = pc.category_id) INNER JOIN `" . $p . "category_description` cd ON (cd.category_id = c.category_id AND cd.language_id = '" . $lang . "') WHERE pc.product_id = %s)";

		$manufacturer = "(SELECT m.name FROM `" . $p . "manufacturer` m WHERE m.manufacturer_id = p.manufacturer_id)";

		$options = "(SELECT GROUP_CONCAT(CONCAT(oo.name, ': ', oo.value) ORDER BY oo.order_option_id SEPARATOR '; ') FROM `" . $p . "order_option` oo WHERE oo.order_product_id = op.order_product_id)";

		$order_dims = function ($o) {
			return array(
				'order_id'     => array('Order ID', $o . '.order_id', 'int'),
				'date'         => array('Order date', 'DATE(' . $o . '.date_added)', 'date'),
				'month'        => array('Month', "DATE_FORMAT(" . $o . ".date_added, '%Y-%m')", 'text'),
				'year'         => array('Year', 'YEAR(' . $o . '.date_added)', 'text'),
				'status'       => array('Order status', 'os.name', 'text'),
				'customer'     => array('Customer', "TRIM(CONCAT(" . $o . ".firstname, ' ', " . $o . ".lastname))", 'text'),
				'email'        => array('Email', $o . '.email', 'text'),
				'telephone'    => array('Telephone', $o . '.telephone', 'text'),
				'country'      => array('Ship to country', $o . '.shipping_country', 'text'),
				'state'        => array('Ship to state', $o . '.shipping_zone', 'text'),
				'city'         => array('Ship to city', $o . '.shipping_city', 'text'),
				'postcode'     => array('Ship to postcode', $o . '.shipping_postcode', 'text'),
				'payment'      => array('Payment method', $o . '.payment_method', 'text'),
				'shipping'     => array('Shipping method', $o . '.shipping_method', 'text'),
				'ip'           => array('Order IP', $o . '.ip', 'text')
			);
		};

		$status_join = "LEFT JOIN `" . $p . "order_status` os ON (os.order_status_id = o.order_status_id AND os.language_id = '" . $lang . "')";

		$sources = array();

		$sources['order_lines'] = array(
			'label'    => 'Sales lines',
			'row_key'  => 'op.order_product_id',
			'from'     => "`" . $p . "order_product` op INNER JOIN `" . $p . "order` o ON (o.order_id = op.order_id) LEFT JOIN `" . $p . "product` p ON (p.product_id = op.product_id) " . $status_join,
			'date'     => 'o.date_added',
			'date_text'=> 'Order date',
			'status'   => 'o.order_status_id',
			'search'   => array('op.name', 'op.model', 'p.mpn', 'p.sku'),
			'dims'     => array_merge(array(
				'mpn'          => array('Part number (MPN)', 'p.mpn', 'text'),
				'product'      => array('Product', 'op.name', 'text'),
				'model'        => array('Model', 'op.model', 'text'),
				'sku'          => array('SKU', 'p.sku', 'text'),
				'category'     => array('Category', sprintf($category, 'op.product_id'), 'text'),
				'manufacturer' => array('Manufacturer', $manufacturer, 'text'),
				'options'      => array('Options', $options, 'text')
			), $order_dims('o')),
			'measures' => array(
				'quantity' => array('Quantity', 'SUM(op.quantity)', 'int', true),
				'revenue'  => array('Revenue', 'SUM((op.price + op.tax) * op.quantity)', 'money', true),
				'orders'   => array('Orders', 'COUNT(DISTINCT op.order_id)', 'int', false),
				'lines'    => array('Order lines', 'COUNT(*)', 'int', true),
				'avg_price'=> array('Average price', 'SUM((op.price + op.tax) * op.quantity) / NULLIF(SUM(op.quantity), 0)', 'money', false)
			),
			'default_dims'     => array('product', 'model'),
			'default_measures' => array('orders', 'quantity', 'revenue')
		);

		$sources['orders'] = array(
			'label'    => 'Orders',
			'row_key'  => 'o.order_id',
			'from'     => "`" . $p . "order` o " . $status_join,
			'date'     => 'o.date_added',
			'date_text'=> 'Order date',
			'status'   => 'o.order_status_id',
			'search'   => array('o.firstname', 'o.lastname', 'o.email', 'o.order_id'),
			'dims'     => $order_dims('o'),
			'measures' => array(
				'orders'  => array('Orders', 'COUNT(*)', 'int', true),
				'revenue' => array('Order total', 'SUM(o.total)', 'money', true),
				'average' => array('Average order', 'AVG(o.total)', 'money', false)
			),
			'default_dims'     => array('month'),
			'default_measures' => array('orders', 'revenue', 'average')
		);

		$sources['customers'] = array(
			'label'    => 'Customers',
			'from'     => "`" . $p . "customer` c LEFT JOIN `" . $p . "customer_group_description` cgd ON (cgd.customer_group_id = c.customer_group_id AND cgd.language_id = '" . $lang . "') LEFT JOIN `" . $p . "order` o ON (o.customer_id = c.customer_id AND o.order_status_id > '0')",
			'detail_from' => "`" . $p . "customer` c LEFT JOIN `" . $p . "customer_group_description` cgd ON (cgd.customer_group_id = c.customer_group_id AND cgd.language_id = '" . $lang . "')",
			'date'     => 'c.date_added',
			'date_text'=> 'Registered',
			'status'   => '',
			'search'   => array('c.firstname', 'c.lastname', 'c.email', 'c.telephone'),
			'dims'     => array(
				'customer_id' => array('Customer ID', 'c.customer_id', 'int'),
				'name'        => array('Name', "TRIM(CONCAT(c.firstname, ' ', c.lastname))", 'text'),
				'email'       => array('Email', 'c.email', 'text'),
				'telephone'   => array('Telephone', 'c.telephone', 'text'),
				'group'       => array('Customer group', 'cgd.name', 'text'),
				'registered'  => array('Registered', 'DATE(c.date_added)', 'date'),
				'active'      => array('Enabled', "IF(c.status = '1', 'Yes', 'No')", 'text'),
				'newsletter'  => array('Newsletter', "IF(c.newsletter = '1', 'Yes', 'No')", 'text')
			),
			'measures' => array(
				'orders'      => array('Orders', 'COUNT(DISTINCT o.order_id)', 'int', true),
				'spent'       => array('Total spent', 'IFNULL(SUM(o.total), 0)', 'money', true),
				'last_order'  => array('Last order', 'DATE(MAX(o.date_added))', 'date', false),
				'first_order' => array('First order', 'DATE(MIN(o.date_added))', 'date', false)
			),
			'default_dims'     => array('name', 'email', 'registered'),
			'default_measures' => array('orders', 'spent', 'last_order'),
			'detail_group'     => 'c.customer_id'
		);

		$sources['products'] = array(
			'label'          => 'Products (including ones that did not sell)',
			'from'           => "`" . $p . "product` p INNER JOIN `" . $p . "product_description` pd ON (pd.product_id = p.product_id AND pd.language_id = '" . $lang . "') LEFT JOIN `" . $p . "order_product` op ON (op.product_id = p.product_id) LEFT JOIN `" . $p . "order` o ON (o.order_id = op.order_id{ON})",
			'detail_from' => "`" . $p . "product` p INNER JOIN `" . $p . "product_description` pd ON (pd.product_id = p.product_id AND pd.language_id = '" . $lang . "')",
			'filters_in_join'=> true,
			'date'           => 'o.date_added',
			'date_text'      => 'Sales period',
			'status'         => 'o.order_status_id',
			'search'         => array('pd.name', 'p.model', 'p.mpn', 'p.sku'),
			'dims'           => array(
				'product_id'   => array('Product ID', 'p.product_id', 'int'),
				'mpn'          => array('Part number (MPN)', 'p.mpn', 'text'),
				'name'         => array('Product', 'pd.name', 'text'),
				'model'        => array('Model', 'p.model', 'text'),
				'sku'          => array('SKU', 'p.sku', 'text'),
				'category'     => array('Category', sprintf($category, 'p.product_id'), 'text'),
				'manufacturer' => array('Manufacturer', $manufacturer, 'text'),
				'price'        => array('Price', 'p.price', 'money'),
				'stock'        => array('Stock', 'p.quantity', 'int'),
				'enabled'      => array('Enabled', "IF(p.status = '1', 'Yes', 'No')", 'text'),
				'added'        => array('Date added', 'DATE(p.date_added)', 'date')
			),
			'measures'       => array(
				'sold'    => array('Units sold', 'SUM(IF(o.order_id IS NULL, 0, op.quantity))', 'int', true),
				'revenue' => array('Revenue', 'SUM(IF(o.order_id IS NULL, 0, (op.price + op.tax) * op.quantity))', 'money', true),
				'orders'  => array('Orders', 'COUNT(DISTINCT o.order_id)', 'int', false)
			),
			'default_dims'     => array('name', 'model', 'stock'),
			'default_measures' => array('sold', 'revenue'),
			'detail_group'     => 'p.product_id'
		);

		foreach ($sources as $key => &$source) {
			$source['key'] = $key;
		}
		unset($source);
		return $sources;
	}

	protected function parts($source, $fields, $totals, $filters) {
		$conditions = array();
		$where = array();

		if (!empty($source['status'])) {
			$conditions[] = !empty($filters['status']) ? $source['status'] . " = '" . (int)$filters['status'] . "'" : $source['status'] . " > '0'";
		}

		if (!empty($filters['date_start'])) {
			$conditions[] = $source['date'] . " >= '" . $this->db->escape($filters['date_start']) . " 00:00:00'";
		}

		if (!empty($filters['date_end'])) {
			if ($filters['date_end'] === '9999-12-31') {
				$conditions[] = $source['date'] . " <= '9999-12-31 23:59:59'";
			} else {
				$end = (new DateTime($filters['date_end']))->modify('+1 day')->format('Y-m-d');
				$conditions[] = $source['date'] . " < '" . $this->db->escape($end) . " 00:00:00'";
			}
		}

		// for sources where the period only limits the sales, not the rows themselves (products)
		if (!empty($source['filters_in_join'])) {
			$from = str_replace('{ON}', $conditions ? ' AND ' . implode(' AND ', $conditions) : '', $source['from']);
		} else {
			$from = $source['from'];
			$where = $conditions;
		}

		if (!$totals && isset($source['detail_from'])) {
			$from = $source['detail_from'];
		}

		$focus = isset($filters['focus']) ? $filters['focus'] : '';
		if ($source['key'] === 'customers' && $focus === 'repeat') {
			$where[] = "c.customer_id IN (SELECT customer_id FROM `" . DB_PREFIX . "order` WHERE order_status_id > '0' AND customer_id > '0' GROUP BY customer_id HAVING COUNT(*) >= 2)";
		}
		if ($source['key'] === 'products' && $focus === 'low_stock') {
			$where[] = "p.status = '1' AND p.quantity <= '" . (int)$filters['threshold'] . "'";
		}
		if ($source['key'] === 'products' && $focus === 'unsold') {
			$period = $conditions ? ' AND ' . str_replace('o.', 'uo.', implode(' AND ', $conditions)) : '';
			$where[] = "p.status = '1' AND p.quantity > '0' AND NOT EXISTS (SELECT 1 FROM `" . DB_PREFIX . "order_product` uop INNER JOIN `" . DB_PREFIX . "order` uo ON (uo.order_id = uop.order_id) WHERE uop.product_id = p.product_id" . $period . ")";
		}

		if (!empty($filters['search'])) {
			$text = $this->db->escape(str_replace(array('!', '%', '_'), array('!!', '!%', '!_'), $filters['search']));

			$like = array();

			foreach ($source['search'] as $column) {
				$like[] = $column . " LIKE '%" . $text . "%' ESCAPE '!'";
			}

			$where[] = '(' . implode(' OR ', $like) . ')';
		}

		$select = array();
		$group = array();

		foreach ($fields as $key) {
			$select[] = $source['dims'][$key][1] . " AS `" . $key . "`";
			$group[] = "`" . $key . "`";
		}

		foreach ($totals as $key) {
			$select[] = $source['measures'][$key][1] . " AS `" . $key . "`";
		}

		if ($totals && $group) {
			$grouping = ' GROUP BY ' . implode(', ', $group);
		} elseif (!$totals && !empty($source['detail_group'])) {
			$grouping = ' GROUP BY ' . $source['detail_group'];
		} else {
			$grouping = '';
		}

		return array(
			'select' => implode(', ', $select),
			'from'   => $from,
			'where'  => $where ? ' WHERE ' . implode(' AND ', $where) : '',
			'group'  => $grouping
		);
	}

	public function getRows($source, $fields, $totals, $filters, $sort, $dir, $start, $limit) {
		$q = $this->parts($source, $fields, $totals, $filters);

		$sql = "SELECT " . $q['select'] . " FROM " . $q['from'] . $q['where'] . $q['group'];

		if ($sort !== '') {
			$order = array('`' . $sort . '` ' . ($dir == 'desc' ? 'DESC' : 'ASC'));
			foreach (array_merge($fields, $totals) as $key) {
				if ($key !== $sort) {
					$order[] = '`' . $key . '` ASC';
				}
			}
			if (!$totals) {
				$order[] = !empty($source['detail_group']) ? $source['detail_group'] : $source['row_key'];
			}
			$sql .= ' ORDER BY ' . implode(', ', $order);
		}

		$sql .= " LIMIT " . max(0, (int)$start) . "," . max(1, (int)$limit);

		return $this->db->query($sql)->rows;
	}

	public function getSummary($source, $totals, $filters) {
		if (!$totals) {
			return array();
		}
		$q = $this->parts($source, array(), $totals, $filters);
		return $this->db->query("SELECT " . $q['select'] . " FROM " . $q['from'] . $q['where'])->row;
	}

	public function getTotal($source, $fields, $totals, $filters) {
		if ($totals && !$fields) {
			return 1;
		}

		$q = $this->parts($source, $fields, $totals, $filters);

		if ($q['group'] !== '') {
			$query = $this->db->query("SELECT COUNT(*) AS total FROM (SELECT " . $q['select'] . " FROM " . $q['from'] . $q['where'] . $q['group'] . ") x");
		} else {
			$query = $this->db->query("SELECT COUNT(*) AS total FROM " . $q['from'] . $q['where']);
		}

		return (int)$query->row['total'];
	}

	public function install() {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "report_builder_saved` (`report_builder_saved_id` INT(11) NOT NULL AUTO_INCREMENT, `name` VARCHAR(128) NOT NULL, `config` TEXT NOT NULL, `user_id` INT(11) NOT NULL DEFAULT 0, `date_added` DATETIME NOT NULL, PRIMARY KEY (`report_builder_saved_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
	}

 private function hasOptionPreferences() {
  if ($this->preferencesReady === null) {
   try { $row = $this->db->query("SELECT COUNT(*) AS total FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = '" . $this->db->escape(DB_PREFIX . 'report_builder_preferences') . "'")->row;
   $this->preferencesReady = (bool)$row['total']; } catch (Throwable $exception) { $this->preferencesReady=false; }
  }
  return $this->preferencesReady;
 }
 public function getOptionPreferences($source) {
  $sources = $this->sources();
  if (!isset($sources[$source])) return null;
  $defaults = array('fields' => array_keys($sources[$source]['dims']), 'totals' => array_keys($sources[$source]['measures']));
  if (!$this->hasOptionPreferences()) return $defaults;
  $row = $this->db->query("SELECT config FROM `" . DB_PREFIX . "report_builder_preferences` WHERE user_id = '" . (int)$this->user->getId() . "' AND source = '" . $this->db->escape($source) . "'")->row;
  $stored = $row ? json_decode($row['config'], true) : null;
  if (!is_array($stored) || !isset($stored['fields'], $stored['totals']) || !is_array($stored['fields']) || !is_array($stored['totals'])) return $defaults;
  foreach (array_merge($stored['fields'], $stored['totals']) as $item) if (!is_string($item)) return $defaults;
  if (!$stored['fields'] && !$stored['totals']) return $defaults;
  return array('fields' => array_values(array_intersect($defaults['fields'], $stored['fields'])), 'totals' => array_values(array_intersect($defaults['totals'], $stored['totals'])));
 }
 public function setOptionSets($sets) {
  if (!$this->hasOptionPreferences()) $this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "report_builder_preferences` (user_id INT(11) NOT NULL, source VARCHAR(20) NOT NULL, config TEXT NOT NULL, date_modified DATETIME NOT NULL, PRIMARY KEY (user_id, source)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
  $this->preferencesReady = true;
  $rows = array();
  foreach ($sets as $source => $value) $rows[] = "('" . (int)$this->user->getId() . "','" . $this->db->escape($source) . "','" . $this->db->escape(json_encode($value)) . "',NOW())";
  $this->db->query("INSERT INTO `" . DB_PREFIX . "report_builder_preferences` (user_id,source,config,date_modified) VALUES " . implode(',', $rows) . " ON DUPLICATE KEY UPDATE config = VALUES(config), date_modified = VALUES(date_modified)");
 }
 public function setOptionPreferences($source, $value) {
  if ($value === null) {
   if ($this->hasOptionPreferences()) $this->db->query("DELETE FROM `" . DB_PREFIX . "report_builder_preferences` WHERE user_id = '" . (int)$this->user->getId() . "' AND source = '" . $this->db->escape($source) . "'");
   return $this->getOptionPreferences($source);
  }
  if (!$this->hasOptionPreferences()) $this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "report_builder_preferences` (user_id INT(11) NOT NULL, source VARCHAR(20) NOT NULL, config TEXT NOT NULL, date_modified DATETIME NOT NULL, PRIMARY KEY (user_id, source)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
  $this->preferencesReady = true;
  $json = $this->db->escape(json_encode($value));
  $this->db->query("INSERT INTO `" . DB_PREFIX . "report_builder_preferences` SET user_id = '" . (int)$this->user->getId() . "', source = '" . $this->db->escape($source) . "', config = '" . $json . "', date_modified = NOW() ON DUPLICATE KEY UPDATE config = '" . $json . "', date_modified = NOW()");
  return $this->getOptionPreferences($source);
 }

	public function getSaved() {
  if (!$this->getCompatibility()['saved_reports']) return array();
		return $this->db->query("SELECT report_builder_saved_id, name FROM `" . DB_PREFIX . "report_builder_saved` WHERE user_id = '" . (int)$this->user->getId() . "' ORDER BY name ASC, report_builder_saved_id ASC")->rows;
	}

	public function getSavedReport($id) {
  if (!$this->getCompatibility()['saved_reports']) return array();
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "report_builder_saved` WHERE report_builder_saved_id = '" . (int)$id . "' AND user_id = '" . (int)$this->user->getId() . "'");

		return $query->row;
	}

	public function addSaved($name, $config, $user_id) {
		$this->db->query("INSERT INTO `" . DB_PREFIX . "report_builder_saved` SET name = '" . $this->db->escape($name) . "', config = '" . $this->db->escape($config) . "', user_id = '" . (int)$user_id . "', date_added = NOW()");

		return $this->db->getLastId();
	}

	public function editSaved($id, $name, $config) {
		$this->db->query("UPDATE `" . DB_PREFIX . "report_builder_saved` SET name = '" . $this->db->escape($name) . "', config = '" . $this->db->escape($config) . "' WHERE report_builder_saved_id = '" . (int)$id . "' AND user_id = '" . (int)$this->user->getId() . "'");
	}

	public function deleteSaved($id) {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "report_builder_saved` WHERE report_builder_saved_id = '" . (int)$id . "' AND user_id = '" . (int)$this->user->getId() . "'");
	}
}
