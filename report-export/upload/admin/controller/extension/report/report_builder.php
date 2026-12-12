<?php
class ControllerExtensionReportReportBuilder extends Controller {
	private $error = array();

	private $params = array('filter_source', 'filter_fields', 'filter_totals', 'filter_range', 'filter_date_start', 'filter_date_end', 'filter_order_status_id', 'filter_search', 'filter_sort', 'filter_dir', 'filter_focus', 'filter_threshold', 'filter_compare', 'filter_order', 'filter_template', 'filter_page_size');

	private $ranges = array(
		'custom'     => 'Custom dates',
		'today'      => 'Today',
		'yesterday'  => 'Yesterday',
		'last_7'     => 'Last 7 days',
		'last_30'    => 'Last 30 days',
		'last_90'    => 'Last 90 days',
		'this_month' => 'This month',
		'last_month' => 'Last month',
		'this_year'  => 'This year',
		'last_year'  => 'Last year'
	);

	private $source_info = array(
		'order_lines' => array('Sales', 'fa-shopping-cart'),
		'orders'      => array('Orders', 'fa-file-text-o'),
		'customers'   => array('Customers', 'fa-users'),
		'products'    => array('Products', 'fa-cubes')
	);

	protected function scalarParams($values) {
		$out = array();
		foreach ($values as $key => $value) {
			if (is_scalar($value)) {
				$out[$key] = (string)$value;
			}
		}
		return $out;
	}

	protected function canView() {
		return $this->config->get('module_report_export_status') && $this->config->get('report_report_builder_status') && $this->user->hasPermission('access', 'extension/report/report_builder');
	}

	protected function deny($status, $message) {
		$this->response->addHeader('HTTP/1.1 ' . $status);
		$this->json(array('error' => $message));
	}

	public function install() {
		if (!$this->user->hasPermission('modify', 'extension/extension/report')) {
			return;
		}
		$this->load->model('extension/report/report_builder');
		$this->model_extension_report_report_builder->install();
	}

	protected function rangeDates($range) {
		$today = new DateTime('today');

		switch ($range) {
			case 'today':
				return array($today->format('Y-m-d'), $today->format('Y-m-d'));
			case 'yesterday':
				$day = (clone $today)->modify('-1 day')->format('Y-m-d');

				return array($day, $day);
			case 'last_7':
				return array((clone $today)->modify('-6 days')->format('Y-m-d'), $today->format('Y-m-d'));
			case 'last_90':
				return array((clone $today)->modify('-89 days')->format('Y-m-d'), $today->format('Y-m-d'));
			case 'last_30':
				return array((clone $today)->modify('-29 days')->format('Y-m-d'), $today->format('Y-m-d'));
			case 'this_month':
				return array($today->format('Y-m-01'), $today->format('Y-m-d'));
			case 'last_month':
				$first = (clone $today)->modify('first day of last month');

				return array($first->format('Y-m-d'), $first->format('Y-m-t'));
			case 'this_year':
				return array($today->format('Y-01-01'), $today->format('Y-m-d'));
			case 'last_year':
				$year = (int)$today->format('Y') - 1;

				return array($year . '-01-01', $year . '-12-31');
		}

		return null;
	}

	public function index() {
  if ($this->user->hasPermission('access', 'extension/module/report_export')) {
   $this->response->redirect($this->url->link('extension/module/report_export', 'user_token=' . $this->session->data['user_token'], true) . '#tab-builder');
   return;
  }
		$this->load->language('extension/report/report_builder');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('setting/setting');

		if (($this->request->server['REQUEST_METHOD'] == 'POST') && $this->validate()) {
			$post = $this->scalarParams($this->request->post);
			$this->model_setting_setting->editSetting('report_report_builder', array(
				'report_report_builder_status' => isset($post['report_report_builder_status']) && $post['report_report_builder_status'] === '1' ? 1 : 0,
				'report_report_builder_sort_order' => isset($post['report_report_builder_sort_order']) ? max(0, min(9999, (int)$post['report_report_builder_sort_order'])) : 0
			));

			$this->session->data['success'] = $this->language->get('text_success');

			$this->response->redirect($this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=report', true));
		}

		$data['error_warning'] = isset($this->error['warning']) ? $this->error['warning'] : '';

		$data['breadcrumbs'] = array();

		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'], true)
		);

		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('text_extension'),
			'href' => $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=report', true)
		);

		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('extension/report/report_builder', 'user_token=' . $this->session->data['user_token'], true)
		);

		$data['action'] = $this->url->link('extension/report/report_builder', 'user_token=' . $this->session->data['user_token'], true);

		$data['cancel'] = $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=report', true);

		foreach (array('status', 'sort_order') as $key) {
			if (isset($this->request->post['report_report_builder_' . $key])) {
				$data['report_report_builder_' . $key] = $this->request->post['report_report_builder_' . $key];
			} else {
				$data['report_report_builder_' . $key] = $this->config->get('report_report_builder_' . $key);
			}
		}

		// OpenCart links already contain HTML entities; templates escape raw URL values.
		foreach (array('action', 'cancel') as $key) {
			$data[$key] = html_entity_decode($data[$key], ENT_QUOTES, 'UTF-8');
		}
		foreach ($data['breadcrumbs'] as &$breadcrumb) {
			$breadcrumb['href'] = html_entity_decode($breadcrumb['href'], ENT_QUOTES, 'UTF-8');
		}
		unset($breadcrumb);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/report/report_builder_form', $data));
	}

	protected function validate() {
		if (!$this->user->hasPermission('modify', 'extension/report/report_builder')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		return !$this->error;
	}

	protected function listParam($get, $name, $allowed, $default, $max = 12) {
		if (!isset($get[$name]) || trim((string)$get[$name]) === '') {
			return $default;
		}

		$out = array();

		foreach (explode(',', (string)$get[$name]) as $key) {
			$key = trim($key);

			if (isset($allowed[$key]) && !in_array($key, $out)) {
				$out[] = $key;
			}
		}

		return array_slice($out, 0, $max);
	}

	protected function build() {
		$this->load->language('extension/report/report_builder');

		$this->load->model('extension/report/report_builder');

		$model = $this->model_extension_report_report_builder;

		$get = $this->scalarParams($this->request->get);

		// a saved report fills in whatever the url does not set
		$saved_id = 0;

		if (!empty($get['saved'])) {
			$saved = $model->getSavedReport((int)$get['saved']);

			if ($saved) {
				$saved_id = (int)$saved['report_builder_saved_id'];

				parse_str(html_entity_decode($saved['config'], ENT_COMPAT, 'UTF-8'), $values);

				foreach ($values as $key => $value) {
					if (in_array($key, $this->params) && !isset($get[$key]) && is_string($value)) {
						$get[$key] = $value;
					}
				}
			}
		}

		$this->load->model('extension/report/report_builder_templates');
		$templates = $this->model_extension_report_report_builder_templates->getTemplates();
		if (isset($get['template']) && isset($templates[$get['template']])) {
			$get = array_merge($templates[$get['template']]['filters'], $get);
			$get['filter_template'] = $get['template'];
		}
		$template_key = isset($get['filter_template']) && isset($templates[$get['filter_template']]) ? $get['filter_template'] : '';
		$data['templates'] = array();
		foreach ($templates as $key => $item) {
			$data['templates'][] = array('key' => $key, 'name' => $item['name'], 'description' => $item['description']);
		}
		$data['template_name'] = $template_key ? $templates[$template_key]['name'] : 'Custom report';
		$data['show_templates'] = !$template_key && !$saved_id;
		$data['filter_template'] = $template_key;
		$sources = $model->sources();

		$source_key = isset($get['filter_source']) && isset($sources[$get['filter_source']]) ? $get['filter_source'] : 'order_lines';

		$source = $sources[$source_key];

		$fields = $this->listParam($get, 'filter_fields', $source['dims'], $source['default_dims']);
		$totals = $this->listParam($get, 'filter_totals', $source['measures'], $source['default_measures']);

		// "-" means the user cleared a list on purpose
		if (isset($get['filter_fields']) && trim($get['filter_fields']) === '-') {
			$fields = array();
		}

		if (isset($get['filter_totals']) && trim($get['filter_totals']) === '-') {
			$totals = array();
		}

		if (!$fields && !$totals) {
			$fields = $source['default_dims'];
			$totals = $source['default_measures'];
		}

		$date = function ($key) use ($get) {
			$value = isset($get[$key]) ? trim($get[$key]) : '';

			if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) {
				return '';
			}
			$parts = explode('-', $value);
			if (!checkdate((int)$parts[1], (int)$parts[2], (int)$parts[0])) {
				return '';
			}
			$date = DateTime::createFromFormat('!Y-m-d', $value);
			return $date && $date->format('Y-m-d') === $value ? $value : '';
		};

		$filters = array(
			'date_start' => $date('filter_date_start'),
			'date_end'   => $date('filter_date_end'),
			'status'     => isset($get['filter_order_status_id']) ? (int)$get['filter_order_status_id'] : 0,
			'search'     => isset($get['filter_search']) ? mb_substr(trim(html_entity_decode($get['filter_search'], ENT_QUOTES, 'UTF-8')), 0, 200, 'UTF-8') : ''
		);

		// a named range is worked out on every run, so saved reports stay current
		$range = isset($get['filter_range']) && isset($this->ranges[$get['filter_range']]) ? $get['filter_range'] : 'custom';

		$dates = $this->rangeDates($range);

		if ($dates) {
			list($filters['date_start'], $filters['date_end']) = $dates;
		}

		$compatibility = $model->getCompatibility();
  $data['report_error'] = $compatibility['sources'][$source_key]['message'];
		if ($range === 'custom') {
			foreach (array('date_start', 'date_end') as $key) {
				if (isset($get['filter_' . $key]) && trim($get['filter_' . $key]) !== '' && $filters[$key] === '') {
					$data['report_error'] = 'Enter valid dates in YYYY-MM-DD format.';
				}
			}
			if ($filters['date_start'] !== '' && $filters['date_end'] !== '' && $filters['date_start'] > $filters['date_end']) {
				$data['report_error'] = 'The start date must be on or before the end date.';
			}
		}
		$data['date_label'] = $source['date_text'];

		$focus_options = array('' => 'All matching records');
		if ($source_key === 'products') {
			$focus_options['unsold'] = 'In stock without sales';
			$focus_options['low_stock'] = 'Low stock';
		} elseif ($source_key === 'customers') {
			$focus_options['repeat'] = 'Repeat customers (2+ recorded orders)';
		}
		$filters['focus'] = isset($get['filter_focus']) && isset($focus_options[$get['filter_focus']]) ? $get['filter_focus'] : '';
		$filters['threshold'] = isset($get['filter_threshold']) ? max(0, min(1000000, (int)$get['filter_threshold'])) : 10;
		$data['focus_options'] = $focus_options;
		$data['filter_focus'] = $filters['focus'];
		$data['filter_threshold'] = $filters['threshold'];
		$data['filter_compare'] = isset($get['filter_compare']) && $get['filter_compare'] === '1' ? 1 : 0;

		$columns = array();

		foreach ($fields as $key) {
			$columns[$key] = array('label' => $source['dims'][$key][0], 'type' => $source['dims'][$key][2], 'total' => false);
		}

		foreach ($totals as $key) {
			$columns[$key] = array('label' => $source['measures'][$key][0], 'type' => $source['measures'][$key][2], 'total' => true);
		}

		$ordered = array();
		foreach ($this->listParam($get, 'filter_order', $columns, array(), 24) as $key) {
			$ordered[$key] = $columns[$key];
		}
		$columns = $ordered + $columns;
		$data['filter_order'] = implode(',', array_keys($columns));
		$data['comparison'] = array();
		$data['comparison_notice'] = '';
		$data['comparison_period'] = '';
		if ($data['filter_compare'] && !$data['report_error']) {
			$compare_totals = array();
			foreach ($totals as $key) {
				if (in_array($source['measures'][$key][2], array('int', 'money'), true)) {
					$compare_totals[] = $key;
				}
			}
			if (!$filters['date_start'] || !$filters['date_end']) {
				$data['comparison_notice'] = 'Choose both dates or a named date range to compare equal-length periods.';
			} elseif (!$compare_totals) {
				$data['comparison_notice'] = 'Select a numeric total to compare. Current stock and prices are not historical measures.';
			} else {
				$start = new DateTime($filters['date_start']);
				$end = new DateTime($filters['date_end']);
				$days = (int)$start->diff($end)->days + 1;
				$previous_end = (clone $start)->modify('-1 day');
				$previous_start = (clone $start)->modify('-' . $days . ' days');
				if ((int)$previous_start->format('Y') < 1) {
					$data['comparison_notice'] = 'The previous period is outside the supported calendar.';
				} else {
					$previous = $filters;
					$previous['date_start'] = $previous_start->format('Y-m-d');
					$previous['date_end'] = $previous_end->format('Y-m-d');
					$now = $model->getSummary($source, $compare_totals, $filters);
					$before = $model->getSummary($source, $compare_totals, $previous);
					$data['comparison_period'] = $filters['date_start'] . ' to ' . $filters['date_end'] . ' vs ' . $previous['date_start'] . ' to ' . $previous['date_end'];
					foreach ($compare_totals as $key) {
						$current = isset($now[$key]) ? (float)$now[$key] : 0;
						$prior = isset($before[$key]) ? (float)$before[$key] : 0;
						$current_missing = in_array($key, array('average', 'avg_price'), true) && !isset($now[$key]);
						$prior_missing = in_array($key, array('average', 'avg_price'), true) && !isset($before[$key]);
						$is_money = $source['measures'][$key][2] === 'money';
						$format = function ($value) use ($is_money) {
							return $is_money ? $this->currency->format($value, $this->config->get('config_currency')) : number_format($value, 0, '.', ',');
						};
						$change = $prior == 0 ? ($current == 0 ? 'No change' : 'No percentage baseline') : sprintf('%+.1f%%', ($current - $prior) / abs($prior) * 100);
						$data['comparison'][] = array('key' => $key, 'label' => $source['measures'][$key][0], 'current' => $current_missing ? 'No average' : $format($current), 'previous' => $prior_missing ? 'No average' : $format($prior), 'change' => $current_missing || $prior_missing ? 'Not comparable' : $change);
					}
				}
			}
		}

		$sort = isset($get['filter_sort']) && isset($columns[$get['filter_sort']]) ? $get['filter_sort'] : ($totals ? $totals[0] : $fields[0]);

		$default_dir = $columns[$sort]['total'] ? 'desc' : 'asc';

		$dir = isset($get['filter_dir']) && in_array($get['filter_dir'], array('asc', 'desc')) ? $get['filter_dir'] : $default_dir;

		$page = isset($get['page']) ? max(1, (int)$get['page']) : 1;

		$export_batch = isset($get['export_batch']) && $get['export_batch'] === '1' && strtolower($this->request->server['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';
		$page_size = isset($get['filter_page_size']) && in_array((int)$get['filter_page_size'], array(20,50,100), true) ? (int)$get['filter_page_size'] : 20;
		$limit = $export_batch ? 250 : $page_size;
		$data['page_size'] = $page_size;
		$data['page_sizes'] = array(20,50,100);

		$total = $data['report_error'] ? 0 : $model->getTotal($source, $fields, $totals, $filters);
		$page = min($page, max(1, (int)ceil($total / $limit)));
  $data['export_pages']=(int)ceil($total/250);

		$data['rows'] = array();

		foreach (($data['report_error'] ? array() : $model->getRows($source, $fields, $totals, $filters, $sort, $dir, ($page - 1) * $limit, $limit)) as $result) {
			$row = array();

			foreach ($columns as $key => $column) {
				$value = isset($result[$key]) ? $result[$key] : '';

				if ($value === '' || $value === null) {
					$row[] = '';
				} elseif ($column['type'] == 'money') {
					$row[] = $this->currency->format($value, $this->config->get('config_currency'));
				} elseif ($column['type'] == 'int') {
					$row[] = (string)(int)$value;
				} else {
					$row[] = html_entity_decode((string)$value, ENT_QUOTES, 'UTF-8');
				}
			}

			$data['rows'][] = $row;
		}

		$data['columns'] = array();

		foreach ($columns as $key => $column) {
			$data['columns'][] = array('key' => $key, 'label' => $column['label'], 'numeric' => in_array($column['type'], array('money', 'int')), 'sorted' => $key == $sort);
		}

		$data['colspan'] = count($columns);

		$data['sources'] = array();

		foreach ($sources as $key => $item) {
			$info = isset($this->source_info[$key]) ? $this->source_info[$key] : array($item['label'], 'fa-table');

			$data['sources'][] = array('key' => $key, 'label' => $info[0], 'icon' => $info[1], 'selected' => $key == $source_key);
		}

		$data['ranges'] = array();

		foreach ($this->ranges as $key => $label) {
			$data['ranges'][] = array('key' => $key, 'label' => $label, 'selected' => $key == $range);
		}

		$data['range_custom'] = $range == 'custom';

		$data['dims'] = array();

		foreach ($source['dims'] as $key => $item) {
			$data['dims'][] = array('key' => $key, 'label' => $item[0], 'checked' => in_array($key, $fields));
		}

		$data['measures'] = array();

		foreach ($source['measures'] as $key => $item) {
			$data['measures'][] = array('key' => $key, 'label' => $item[0], 'checked' => in_array($key, $totals));
		}

		$data['has_status'] = !empty($source['status']);

		$this->load->model('localisation/order_status');

		$data['order_statuses'] = $data['has_status'] && $compatibility['sources'][$source_key]['ready'] ? $this->model_localisation_order_status->getOrderStatuses() : array();

		$data['saved_list'] = $model->getSaved();
		$data['favorites'] = array();
		foreach (array_slice($data['saved_list'], 0, 6) as $favorite) {
			$data['favorites'][] = array('id' => (int)$favorite['report_builder_saved_id'], 'name' => $favorite['name']);
		}
		if ($saved_id && isset($saved['name'])) {
			$data['template_name'] = $saved['name'];
		}
		$data['saved_id'] = $saved_id;
		$data['can_modify'] = $this->user->hasPermission('modify', 'extension/report/report_builder');

		$data['user_token'] = $this->session->data['user_token'];

		$values = array(
			'filter_source'          => $source_key,
			'filter_fields'          => $fields ? implode(',', $fields) : '-',
			'filter_totals'          => $totals ? implode(',', $totals) : '-',
			'filter_range'           => $range,
			'filter_date_start'      => $filters['date_start'],
			'filter_date_end'        => $filters['date_end'],
			'filter_order_status_id' => $filters['status'],
			'filter_search'          => $filters['search'],
			'filter_sort'            => $sort,
			'filter_dir'             => $dir,
			'filter_focus' => $filters['focus'],
			'filter_threshold' => $filters['threshold'],
			'filter_compare' => $data['filter_compare'],
			'filter_order' => $data['filter_order'],
			'filter_template' => $template_key,
   'filter_page_size' => $page_size
		);

		$url = $saved_id ? '&saved=' . $saved_id : '';

		foreach ($values as $key => $value) {
			$url .= '&' . $key . '=' . urlencode($value);
		}

		$pagination = new Pagination();
		$pagination->total = $total;
		$pagination->page = $page;
		$pagination->limit = $limit;
		$pagination->url = $this->url->link('report/report', 'user_token=' . $this->session->data['user_token'] . '&code=report_builder' . $url . '&page={page}', true);

		$data['pagination'] = $pagination->render();

		$data['results'] = sprintf($this->language->get('text_pagination'), ($total) ? (($page - 1) * $limit) + 1 : 0, ((($page - 1) * $limit) > ($total - $limit)) ? $total : ((($page - 1) * $limit) + $limit), $total, ceil($total / $limit));

		$data['filter_source'] = $source_key;
		$data['filter_fields'] = $values['filter_fields'];
		$data['filter_totals'] = $values['filter_totals'];
		$data['filter_date_start'] = $data['report_error'] && isset($get['filter_date_start']) ? $get['filter_date_start'] : $filters['date_start'];
		$data['filter_date_end'] = $data['report_error'] && isset($get['filter_date_end']) ? $get['filter_date_end'] : $filters['date_end'];
		$data['filter_order_status_id'] = $filters['status'];
		$data['filter_search'] = $filters['search'];
		$data['filter_sort'] = $sort;
		$data['filter_dir'] = $dir;

		return $data;
	}

	public function report() {

  if (PHP_VERSION_ID < 70400 || !extension_loaded('mbstring')) {
   return '<div class="alert alert-danger rb-error" role="alert">Reports need PHP 7.4 or newer and mbstring. Ask the store administrator to enable the required runtime.</div>';
  }

		if (!$this->canView()) {
			$this->response->addHeader('HTTP/1.1 403 Forbidden');
			return '<div class="alert alert-danger">Report Builder is disabled or access is denied.</div>';
		}
		$data = $this->build();
  $preferences = $this->model_extension_report_report_builder->getOptionPreferences($data['filter_source']);
  $data['option_fields_json'] = json_encode($preferences['fields']);
  $data['option_totals_json'] = json_encode($preferences['totals']);
  $data['option_sources'] = array();
  $groups = array(
   'order_lines'=>array('Product'=>array('product','model','sku','mpn','category','manufacturer','options'),'Order'=>array('order_id','date','month','year','status','customer','email','telephone','country','state','city','postcode','payment','shipping','ip')),
   'orders'=>array('Order'=>array('order_id','date','month','year','status','customer','email','telephone','country','state','city','postcode','payment','shipping','ip')),
   'customers'=>array('Customer'=>array('customer_id','name','email','telephone','group','registered','active','newsletter')),
   'products'=>array('Product'=>array('product_id','name','model','sku','mpn','category','manufacturer'),'Inventory'=>array('stock','price','enabled','added'))
  );
  foreach ($this->model_extension_report_report_builder->sources() as $key => $definition) {
   $prefs = $this->model_extension_report_report_builder->getOptionPreferences($key);
   $field_groups = array(); foreach ($groups[$key] as $label=>$keys) { $items=array(); foreach ($keys as $field) if (isset($definition['dims'][$field])) $items[$field]=$definition['dims'][$field]; $field_groups[]=array('label'=>$label,'items'=>$items); }
   $data['option_sources'][] = array('key' => $key, 'label' => $this->source_info[$key][0], 'fields' => $definition['dims'], 'groups'=>$field_groups, 'totals' => $definition['measures'], 'preferences' => $prefs, 'active' => $key === $data['filter_source']);
  }
  foreach ($data['dims'] as &$item) $item['visible'] = $item['checked'] || in_array($item['key'], $preferences['fields'], true);
  unset($item);
  foreach ($data['measures'] as &$item) $item['visible'] = $item['checked'] || in_array($item['key'], $preferences['totals'], true);
  unset($item);


		$data['results_html'] = $this->load->view('extension/report/report_builder_results', $data);

  $this->load->model('extension/module/report_export_ui');
  $data = array_merge($data, $this->model_extension_module_report_export_ui->context());
  $data['news_scope'] = 'user-' . (int)$this->user->getId();
  // The installed version, and whether this page may look for a newer one: the same setting as on the settings page.
  // The browser asks, the store's server does not. Nothing here leaves the store.
  $data['report_export_version'] = '3.2.11';
  $update_check = $this->config->get('module_report_export_update_check');
  $data['update_check'] = ($update_check === null) ? true : (bool)$update_check;
  $data['help_guide'] = $this->load->view('extension/module/report_export_help', $data);
		return $this->load->view('extension/report/report_builder_info', $data);
	}

	public function results() {
  if (PHP_VERSION_ID < 70400 || !extension_loaded('mbstring')) {
   $this->response->addHeader('HTTP/1.1 409 Conflict');
   $this->response->setOutput('<div class="alert alert-danger rb-error" role="alert">Reports need PHP 7.4 or newer and mbstring.</div>'); return;
  }

		$this->load->language('extension/report/report_builder');

		if (!$this->canView()) {
			$this->response->addHeader('HTTP/1.1 403 Forbidden');
			$this->response->setOutput('Report Builder is disabled or access is denied.');

			return;
		}

		$data = $this->build();
		if ($data['report_error']) {
			$this->response->addHeader('HTTP/1.1 400 Bad Request');
		}
		$this->response->setOutput($this->load->view('extension/report/report_builder_results', $data));
	}

	protected function json($data) {
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($data));
	}

	public function save() {
		if ($this->request->server['REQUEST_METHOD'] !== 'POST') {
			$this->response->addHeader('Allow: POST');
			$this->deny('405 Method Not Allowed', 'Use POST for saved reports.');
			return;
		}
		if (!$this->canView()) {
			$this->deny('403 Forbidden', 'Report Builder is disabled or access is denied.');
			return;
		}
		$this->request->post = $this->scalarParams($this->request->post);
		$this->load->language('extension/report/report_builder');

		if (!$this->user->hasPermission('modify', 'extension/report/report_builder')) {
			$this->deny('403 Forbidden', $this->language->get('error_permission'));

			return;
		}

		$name = isset($this->request->post['name']) ? trim(html_entity_decode($this->request->post['name'], ENT_COMPAT, 'UTF-8')) : '';
		$name = mb_substr(strip_tags($name), 0, 120, 'UTF-8');

		if ($name === '') {
			$this->deny('400 Bad Request', $this->language->get('error_name'));

			return;
		}

		if (strlen(isset($this->request->post['config']) ? $this->request->post['config'] : '') > 8192) {
			$this->deny('413 Payload Too Large', 'Saved report settings are too large.');
			return;
		}

		parse_str(html_entity_decode(isset($this->request->post['config']) ? $this->request->post['config'] : '', ENT_COMPAT, 'UTF-8'), $values);

		$keep = array();

		foreach ($this->params as $key) {
			if (isset($values[$key]) && is_string($values[$key]) && $values[$key] !== '') {
				$keep[$key] = $values[$key];
			}
		}

		$config = http_build_query($keep);

		$this->load->model('extension/report/report_builder');

		$id = isset($this->request->post['id']) ? (int)$this->request->post['id'] : 0;

		if ($id && !$this->model_extension_report_report_builder->getSavedReport($id)) {
			$this->deny('404 Not Found', 'Saved report not found.');
			return;
		}
		if ($id) {
			$this->model_extension_report_report_builder->editSaved($id, $name, $config);
		} else {
			$id = $this->model_extension_report_report_builder->addSaved($name, $config, $this->user->getId());
		}

		$this->json(array('success' => true, 'id' => $id));
	}

	public function delete() {
		if ($this->request->server['REQUEST_METHOD'] !== 'POST') {
			$this->response->addHeader('Allow: POST');
			$this->deny('405 Method Not Allowed', 'Use POST for saved reports.');
			return;
		}
		if (!$this->canView()) {
			$this->deny('403 Forbidden', 'Report Builder is disabled or access is denied.');
			return;
		}
		$this->request->post = $this->scalarParams($this->request->post);
		$this->load->language('extension/report/report_builder');

		if (!$this->user->hasPermission('modify', 'extension/report/report_builder')) {
			$this->deny('403 Forbidden', $this->language->get('error_permission'));

			return;
		}

		$this->load->model('extension/report/report_builder');

		$id = isset($this->request->post['id']) ? (int)$this->request->post['id'] : 0;
		if (!$id || !$this->model_extension_report_report_builder->getSavedReport($id)) {
			$this->deny('404 Not Found', 'Saved report not found.');
			return;
		}
		$this->model_extension_report_report_builder->deleteSaved($id);

		$this->json(array('success' => true));
	}

 public function options() {
  if ($this->request->server['REQUEST_METHOD'] !== 'POST') { $this->response->addHeader('Allow: POST'); $this->deny('405 Method Not Allowed', 'Use POST.'); return; }
  if (!$this->canView()) { $this->deny('403 Forbidden', 'Report access is required.'); return; }
  $raw = isset($this->request->post['data']) && is_string($this->request->post['data']) ? html_entity_decode($this->request->post['data'], ENT_COMPAT, 'UTF-8') : '';
  if (strlen($raw) > 8192) { $this->deny('413 Payload Too Large', 'Options are too large.'); return; }
  $value = json_decode($raw, true, 8);
  if (!is_array($value) || array_diff(array_keys($value), array('source', 'fields', 'totals', 'reset')) || !isset($value['source']) || !is_string($value['source'])) { $this->deny('400 Bad Request', 'Invalid options.'); return; }
  $this->load->model('extension/report/report_builder');
  $sources = $this->model_extension_report_report_builder->sources();
  $source = $value['source'];
  if (!isset($sources[$source])) { $this->deny('400 Bad Request', 'Unknown report source.'); return; }
  if (isset($value['reset']) && $value['reset'] !== true) { $this->deny('400 Bad Request', 'Invalid reset.'); return; }
  if (!empty($value['reset'])) {
   $preferences = $this->model_extension_report_report_builder->setOptionPreferences($source, null);
  } else {
   foreach (array('fields' => 'dims', 'totals' => 'measures') as $key => $allowed) {
    if (!isset($value[$key]) || !is_array($value[$key]) || count($value[$key]) > count($sources[$source][$allowed])) { $this->deny('400 Bad Request', 'Invalid option list.'); return; }
    $seen = array();
    foreach ($value[$key] as $item) {
     if (!is_string($item) || !isset($sources[$source][$allowed][$item]) || isset($seen[$item])) { $this->deny('400 Bad Request', 'Unknown or repeated option.'); return; }
     $seen[$item] = true;
    }
    $value[$key] = array_values($value[$key]);
   }
   if (!$value['fields'] && !$value['totals']) { $this->deny('400 Bad Request', 'Keep at least one option available.'); return; }
   $preferences = $this->model_extension_report_report_builder->setOptionPreferences($source, array('fields' => $value['fields'], 'totals' => $value['totals']));
  }
  $this->json(array('ok' => true, 'preferences' => $preferences));
 }


 public function optionSets() {
  if ($this->request->server['REQUEST_METHOD'] !== 'POST') { $this->response->addHeader('Allow: POST'); $this->deny('405 Method Not Allowed', 'Use POST.'); return; }
  if (!$this->canView()) { $this->deny('403 Forbidden', 'Report access is required.'); return; }
  $raw = isset($this->request->post['data']) && is_string($this->request->post['data']) ? html_entity_decode($this->request->post['data'], ENT_COMPAT, 'UTF-8') : '';
  if (strlen($raw) > 32768) { $this->deny('413 Payload Too Large', 'Options are too large.'); return; }
  $sets = json_decode($raw, true, 8);
  $this->load->model('extension/report/report_builder');
  $sources = $this->model_extension_report_report_builder->sources();
  if (!is_array($sets) || !$sets || array_diff(array_keys($sets), array_keys($sources))) { $this->deny('400 Bad Request', 'Invalid sources.'); return; }
  foreach ($sets as $source => &$value) {
   if (!is_array($value) || count($value) !== 2 || array_diff(array_keys($value), array('fields', 'totals'))) { $this->deny('400 Bad Request', 'Invalid options.'); return; }
   foreach (array('fields' => 'dims', 'totals' => 'measures') as $key => $allowed) {
    if (!isset($value[$key]) || !is_array($value[$key]) || count($value[$key]) > count($sources[$source][$allowed]) || ($value[$key] && array_keys($value[$key]) !== range(0, count($value[$key]) - 1))) { $this->deny('400 Bad Request', 'Invalid option list.'); return; }
    $seen = array();
    foreach ($value[$key] as $item) {
     if (!is_string($item) || !isset($sources[$source][$allowed][$item]) || isset($seen[$item])) { $this->deny('400 Bad Request', 'Unknown or repeated option.'); return; }
     $seen[$item] = true;
    }
   }
   if (!$value['fields'] && !$value['totals']) { $this->deny('400 Bad Request', 'Keep at least one option per source.'); return; }
  }
  unset($value);
  $this->model_extension_report_report_builder->setOptionSets($sets);
  $this->json(array('ok' => true, 'preferences' => $sets));
 }

}
