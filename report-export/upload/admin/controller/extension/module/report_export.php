<?php
class ControllerExtensionModuleReportExport extends Controller {
	private $error = array();

	private $delimiters = array(
		'comma'     => ',',
		'semicolon' => ';',
		'tab'       => "\t"
	);

	private $defaults = array(
		'status'         => 0,
		'show_lists'     => 1,
		'show_reports'   => 1,
		'hidden_routes'  => '',
		'excel_numbers'  => 1,
		'excel_freeze'   => 1,
		'excel_filter'   => 1,
		'delimiter'      => 'comma',
		'bom'            => 1,
		'max_rows'       => 20000,
		'max_pages'      => 500,
		'filename'       => '{name}_{date}',
		'log'            => 1,
  'log_retention_days' => 0,
  // 1 = the settings page may ask webguardservices.com for the latest version number (see report_export_version.js).
  'update_check' => 1
	);

	public function install() {
		if (!$this->lifecycleAllowed('install')) return;
		$this->load->model('setting/setting');

		$settings = array();

		foreach ($this->defaults as $key => $value) {
			$settings['module_report_export_' . $key] = $value;
		}

		$settings['module_report_export_status'] = 1;

		$this->model_setting_setting->editSetting('module_report_export', $settings);

		$this->createLog();
  $this->configureIncludedReports();
	}

	public function uninstall() {
		if (!$this->lifecycleAllowed('uninstall')) return;
		$this->load->model('setting/setting');

		$this->model_setting_setting->deleteSetting('module_report_export');
  $this->load->model('setting/extension');
  $this->model_setting_extension->uninstall('report', 'report_builder');
  // Saved reports, personal choices and export history intentionally survive uninstall.
	}


	// Hooks may only run through OpenCart's authorized module manager.
	protected function lifecycleAllowed($action) {
		$route = isset($this->request->get['route']) ? $this->request->get['route'] : '';
		$extension = isset($this->request->get['extension']) ? $this->request->get['extension'] : '';
		if ($route !== 'extension/extension/module/' . $action || $extension !== 'report_export' || !$this->user->hasPermission('modify', 'extension/extension/module')) {
			$this->response->addHeader('HTTP/1.1 403 Forbidden');
			$this->response->setOutput('Use the authorized OpenCart module manager.');
			return false;
		}
		return true;
	}

 protected function configureIncludedReports() {
  if (version_compare(VERSION, '3.0.0.0', '<')) return;
  $this->load->model('setting/extension');
  $this->model_setting_extension->install('report', 'report_builder');
  $this->load->model('extension/report/report_builder');
  $this->model_extension_report_report_builder->install();
  $saved = $this->model_setting_setting->getSetting('report_report_builder');
  if (!isset($saved['report_report_builder_status'])) {
   $this->model_setting_setting->editSetting('report_report_builder', array('report_report_builder_status' => 1, 'report_report_builder_sort_order' => 0));
  }
  $this->load->model('user/user_group');
  foreach (array('report/report', 'extension/report/report_builder') as $route) {
   foreach (array('access', 'modify') as $kind) $this->model_user_user_group->addPermission($this->user->getGroupId(), $kind, $route);
  }
  // Retire only the former standalone modification; combined XML owns its operations.
  $this->db->query("DELETE FROM `" . DB_PREFIX . "modification` WHERE code = 'report_builder'");
 }

	protected function createLog() {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "report_export_log` (`report_export_log_id` INT(11) NOT NULL AUTO_INCREMENT, `user_id` INT(11) NOT NULL DEFAULT 0, `username` VARCHAR(64) NOT NULL DEFAULT '', `name` VARCHAR(64) NOT NULL DEFAULT '', `format` VARCHAR(8) NOT NULL DEFAULT '', `row_count` INT(11) NOT NULL DEFAULT 0, `ip` VARCHAR(45) NOT NULL DEFAULT '', `date_added` DATETIME NOT NULL, PRIMARY KEY (`report_export_log_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
	}

	// a saved setting, or the default when it was never saved (older installs)
	protected function setting($key) {
		$value = $this->config->get('module_report_export_' . $key);

		return $value === null ? $this->defaults[$key] : $value;
	}

	protected function runtimeReady() {
		return PHP_VERSION_ID >= 70400 && extension_loaded('mbstring');
	}

	protected function tokenName() {
		return version_compare(VERSION, '3.0.0.0', '>=') ? 'user_token' : 'token';
	}

	protected function tokenQuery() {
		$key = $this->tokenName();
		$value = isset($this->session->data[$key]) ? $this->session->data[$key] : '';

		return $key . '=' . $value;
	}

	protected function extensionListRoute() {
		return version_compare(VERSION, '3.0.0.0', '>=') ? 'marketplace/extension' : 'extension/extension';
	}

	protected function clean($value) {
		return htmlspecialchars(html_entity_decode((string)$value, ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8');
	}

	public function index() {
		$this->load->language('extension/module/report_export');

		$this->document->setTitle($this->language->get('heading_title'));

		$language_keys = array(
			'heading_title', 'text_home', 'text_extension', 'text_edit', 'text_enabled', 'text_disabled',
			'text_no_log', 'text_confirm', 'tab_general', 'tab_excel', 'tab_csv', 'tab_limits', 'tab_log',
			'entry_status', 'entry_show_lists', 'entry_show_reports', 'entry_hidden_routes', 'entry_filename',
			'entry_excel_numbers', 'entry_excel_freeze', 'entry_excel_filter', 'entry_delimiter', 'entry_bom',
			'entry_max_rows', 'entry_max_pages', 'entry_log', 'column_date', 'column_user', 'column_name',
			'column_format', 'column_rows', 'column_ip', 'button_save', 'button_cancel', 'button_clear',
			'catalog_requirements', 'catalog_php_requirement', 'catalog_available', 'catalog_missing', 'tab_formats',
			'entry_update_check', 'help_update_check', 'text_update_available', 'text_update_installed', 'button_update_notes', 'button_update_contact', 'button_update_later', 'text_version', 'text_check_version'
		);

		foreach ($language_keys as $key) {
			$data[$key] = $this->language->get($key);
		}

		$this->load->model('setting/setting');

		if (($this->request->server['REQUEST_METHOD'] == 'POST') && $this->validate()) {
			$post = $this->request->post;

			$settings = array();

			foreach ($this->defaults as $key => $default) {
				$value = isset($post['module_report_export_' . $key]) ? $post['module_report_export_' . $key] : (is_int($default) && $default <= 1 && !in_array($key, array('max_rows', 'max_pages')) ? 0 : $default);

				$settings['module_report_export_' . $key] = is_scalar($value) ? $value : $default;
			}

			foreach (array('status', 'show_lists', 'show_reports', 'excel_numbers', 'excel_freeze', 'excel_filter', 'bom', 'log', 'update_check') as $key) {
				$settings['module_report_export_' . $key] = empty($post['module_report_export_' . $key]) ? 0 : 1;
			}

			if (!isset($this->delimiters[$settings['module_report_export_delimiter']])) {
				$settings['module_report_export_delimiter'] = $this->defaults['delimiter'];
			}

			$settings['module_report_export_max_rows'] = max(100, min(200000, (int)$settings['module_report_export_max_rows']));
			$settings['module_report_export_max_pages'] = max(1, min(5000, (int)$settings['module_report_export_max_pages']));
   $days=(int)$settings['module_report_export_log_retention_days'];
   $settings['module_report_export_log_retention_days']=in_array($days,array(0,30,90,365),true)?$days:0;

			$name = trim($settings['module_report_export_filename']);

			$settings['module_report_export_filename'] = $name !== '' ? $name : $this->defaults['filename'];

			$this->model_setting_setting->editSetting('module_report_export', $settings);
   $this->configureIncludedReports();
   if (isset($post['report_report_builder_status'])) {
    $report_settings = $this->model_setting_setting->getSetting('report_report_builder');
    $report_settings['report_report_builder_status'] = $post['report_report_builder_status'] === '1' ? 1 : 0;
    $this->model_setting_setting->editSetting('report_report_builder', $report_settings);
   }

			$this->session->data['success'] = $this->language->get('text_success');

			$this->response->redirect($this->url->link('extension/module/report_export', $this->tokenQuery(), true));
		}

		$data['error_warning'] = isset($this->error['warning']) ? $this->error['warning'] : '';
		if (!$this->runtimeReady()) {
			$data['error_warning'] = $this->language->get('error_runtime');
		}

		$data['success'] = '';

		if (isset($this->session->data['success'])) {
			$data['success'] = $this->session->data['success'];

			unset($this->session->data['success']);
		}

		$data['breadcrumbs'] = array();

		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', $this->tokenQuery(), true)
		);

		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('text_extension'),
			'href' => $this->url->link($this->extensionListRoute(), $this->tokenQuery() . '&type=module', true)
		);

		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('extension/module/report_export', $this->tokenQuery(), true)
		);

		$data['action'] = $this->url->link('extension/module/report_export', $this->tokenQuery(), true);

		$data['cancel'] = $this->url->link($this->extensionListRoute(), $this->tokenQuery() . '&type=module', true);

		$data['clear'] = $this->url->link('extension/module/report_export/clearLog', $this->tokenQuery(), true);

		foreach ($this->defaults as $key => $default) {
			if (isset($this->request->post['module_report_export_' . $key])) {
				$value = $this->request->post['module_report_export_' . $key];
			} else {
				$value = $this->setting($key);
			}

			if (in_array($key, array('hidden_routes', 'filename'))) {
				$value = $this->clean($value);
			}

			$data['module_report_export_' . $key] = $value;
		}

		$data['delimiters'] = array();

		foreach (array_keys($this->delimiters) as $key) {
			$data['delimiters'][] = array(
				'value' => $key,
				'text'  => $this->language->get('text_delimiter_' . $key)
			);
		}

		$this->createLog();

  $data['log_total']=(int)$this->db->query("SELECT COUNT(*) n FROM `".DB_PREFIX."report_export_log`")->row['n'];
  $log_page=isset($this->request->get['log_page']) && is_scalar($this->request->get['log_page']) ? max(1,(int)$this->request->get['log_page']) : 1;
  $log_page=min($log_page,max(1,(int)ceil($data['log_total']/20)));
  $data['logs']=$this->db->query("SELECT * FROM `".DB_PREFIX."report_export_log` ORDER BY report_export_log_id DESC LIMIT ".(($log_page-1)*20).",20")->rows;
  $pager=new Pagination();$pager->total=$data['log_total'];$pager->page=$log_page;$pager->limit=20;
  $pager->url=$this->url->link('extension/module/report_export',$this->tokenQuery().'&log_page={page}',true).'#tab-log';
  $data['log_pagination']=$pager->render();
  $data['log_export_href']=$this->url->link('extension/module/report_export/exportLog',$this->tokenQuery(),true);

		foreach ($data['logs'] as &$log) {
			foreach (array('date_added', 'username', 'name', 'format', 'ip') as $key) {
				$log[$key] = $this->clean($log[$key]);
			}
		}

		unset($log);

  $this->load->model('extension/report/report_builder');
  $data['report_compatibility']=$this->model_extension_report_report_builder->getCompatibility();
  $data['included_report_status'] = isset($this->request->post['report_report_builder_status']) ? $this->request->post['report_report_builder_status'] === '1' : (bool)$this->config->get('report_report_builder_status');
  $data['included_report_href'] = $this->user->hasPermission('access', 'extension/report/report_builder') && $this->user->hasPermission('access', 'report/report') && $data['included_report_status'] ? $this->url->link('report/report', $this->tokenQuery() . '&code=report_builder', true) : '';
		$data['export_requirements'] = array('php' => PHP_VERSION, 'opencart' => VERSION, 'mbstring' => extension_loaded('mbstring'));

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

  $this->load->model('extension/module/report_export_ui');
  $data=array_merge($data,$this->model_extension_module_report_export_ui->context());
  $data['news_scope']='user-'.(int)$this->user->getId();
  // The installed version, and whether this page may look for a newer one. Nothing here leaves the store.
  $data['report_export_version']='3.2.11';
  $data['update_check']=(bool)$this->setting('update_check');
  $data['help_guide']=$this->load->view('extension/module/report_export_help',$data);
		$this->response->setOutput($this->load->view('extension/module/report_export', $data));
	}

	protected function validate() {
		if (!$this->user->hasPermission('modify', 'extension/module/report_export')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		return !$this->error;
	}

 public function exportLog() {
  if (($this->request->server['REQUEST_METHOD'] ?? '')!=='POST') { $this->response->addHeader('Allow: POST');$this->fail(405,'Use Download history.'); }
  if (!$this->user->isLogged() || !$this->user->hasPermission('access','extension/module/report_export')) $this->fail(403,'History access denied.');
  $this->createLog();
  $rows=$this->db->query("SELECT date_added,username,name,format,row_count,ip FROM `".DB_PREFIX."report_export_log` ORDER BY report_export_log_id DESC LIMIT 10000")->rows;
  $fp=fopen('php://temp','w+');fwrite($fp,"\xEF\xBB\xBF");
  fputcsv($fp,array('Date','Admin','Report','Format','Rows','IP'),',','"','');
  foreach($rows as $row)fputcsv($fp,array_map(array($this,'sanitizeCell'),array_values($row)),',','"','');
  rewind($fp);$csv=stream_get_contents($fp);fclose($fp);
  $this->response->addHeader('Content-Type: text/csv; charset=UTF-8');
  $this->response->addHeader('Content-Disposition: attachment; filename="report-export-history.csv"');
  $this->response->addHeader('Cache-Control: no-store');$this->response->addHeader('X-Content-Type-Options: nosniff');
  $this->response->setOutput($csv);
 }

	public function clearLog() {
		if ($this->request->server['REQUEST_METHOD'] !== 'POST') {
			header('Allow: POST');
			$this->fail(405, 'Use the Clear log button to clear export history.');
		}
		$this->load->language('extension/module/report_export');
		if (!$this->user->hasPermission('modify', 'extension/module/report_export')) {
			$this->fail(403, $this->language->get('error_permission'));
		}

		if ($this->user->hasPermission('modify', 'extension/module/report_export')) {
			$this->createLog();

			$this->db->query("TRUNCATE TABLE `" . DB_PREFIX . "report_export_log`");

			$this->session->data['success'] = $this->language->get('text_log_cleared');
		}

		$this->response->redirect($this->url->link('extension/module/report_export', $this->tokenQuery(), true));
	}

	// Loads the table export script on admin pages (see install.xml); empty when the extension is off or the user has no access.
	public function footer() {
		if (!$this->runtimeReady() || !$this->setting('status') || !$this->user->isLogged() || !$this->user->hasPermission('access', 'extension/module/report_export')) {
			return '';
		}

		$hidden = array();

		foreach (preg_split('/\R/', (string)$this->setting('hidden_routes')) as $route) {
			$route = trim($route);

			if ($route !== '') {
				$hidden[] = $route;
			}
		}

		$config = array(
			'lists'    => (bool)$this->setting('show_lists'),
			'reports'  => (bool)$this->setting('show_reports'),
			'hidden'   => $hidden,
			'maxRows'  => (int)$this->setting('max_rows'),
			'maxPages' => (int)$this->setting('max_pages')
		);

		$file = DIR_APPLICATION . 'view/javascript/report_export_tables.js';

		return '<script type="text/javascript">window.reportExportConfig = ' . json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';</script>' . "\n" . '<script type="text/javascript" src="view/javascript/report_export_tables.js?v=3.2.11-' . (is_file($file) ? filemtime($file) : 1) . '"></script>';
	}

	// Receives the rows of any admin table from the browser (see report_export_tables.js) and returns them as a file.
	public function table() {
		$this->load->language('extension/module/report_export');

		if (!$this->setting('status') || !$this->user->hasPermission('access', 'extension/module/report_export')) {
			$this->fail(403, $this->language->get('error_permission_export'));
		}

		if ($this->request->server['REQUEST_METHOD'] != 'POST' || !isset($this->request->post['data']) || !is_string($this->request->post['data'])) {
			$this->fail(400, $this->language->get('error_failed'));
		}

		if (!$this->runtimeReady()) {
			$this->fail(503, $this->language->get('error_runtime'));
		}

		// the request class escapes post values, so undo exactly that before reading the json
		$raw = html_entity_decode($this->request->post['data'], ENT_COMPAT, 'UTF-8');
		if (strlen($raw) > 8 * 1024 * 1024) {
			$this->fail(413, 'Export is too large. Narrow the filters or reduce the row limit.');
		}
		$payload = json_decode($raw, true);

		if (!is_array($payload) || !isset($payload['head']) || !isset($payload['rows']) || !is_array($payload['head']) || !is_array($payload['rows'])) {
			$this->fail(400, $this->language->get('error_failed'));
		}

		$max_rows = max(100, min(200000, (int)$this->setting('max_rows')));
		if (count($payload['rows']) > $max_rows || count($payload['head']) > 5) {
			$this->fail(413, 'Export is too large. Narrow the filters or reduce the row limit.');
		}
		$cell_count = 0;
		$clean = function ($rows) use (&$cell_count) {
			$out = array();
			foreach ($rows as $row) {
				if (!is_array($row) || count($row) > 100) {
					$this->fail(400, 'Invalid export table. Reload the page and try again.');
				}
				$cell_count += count($row);
				if ($cell_count > 250000) {
					$this->fail(413, 'Export is too large. Narrow the filters or reduce the row limit.');
				}
				$values = array();
				foreach (array_values($row) as $cell) {
					if (!is_scalar($cell) && $cell !== null) {
						$this->fail(400, 'Invalid export cell. Reload the page and try again.');
					}
					$value = (string)$cell;
					if (mb_strlen($value, 'UTF-8') > 32000) {
						$this->fail(413, 'An export cell is too long. Shorten the value and try again.');
					}
					$values[] = $value;
				}
				$out[] = $values;
			}
			return $out;
		};
		$head = $clean($payload['head']);
		$rows = $clean($payload['rows']);

		if (isset($this->request->post['name']) && !is_string($this->request->post['name'])) {
			$this->fail(400, 'Invalid export name. Reload the page and try again.');
		}
		$code = $this->cleanCode(isset($this->request->post['name']) ? $this->request->post['name'] : '');

		$code = substr($code !== '' ? $code : 'table', 0, 40);

		$format = isset($this->request->post['format']) ? $this->request->post['format'] : 'xlsx';
		if (!in_array($format, array('csv', 'xlsx'), true)) {
			$this->fail(400, 'Unsupported export format. Choose Excel or CSV.');
		}
		$csv = $format === 'csv';

		if ($this->setting('log')) {
			$this->createLog();

			$this->db->query("INSERT INTO `" . DB_PREFIX . "report_export_log` SET user_id = '" . (int)$this->user->getId() . "', username = '" . $this->db->escape($this->user->getUserName()) . "', name = '" . $this->db->escape($code) . "', format = '" . ($csv ? 'csv' : 'xlsx') . "', row_count = '" . count($rows) . "', ip = '" . $this->db->escape(isset($this->request->server['REMOTE_ADDR']) ? $this->request->server['REMOTE_ADDR'] : '') . "', date_added = NOW()");
		}

  $days=(int)$this->setting('log_retention_days');
  if ($this->setting('log') && in_array($days,array(30,90,365),true) && (int)$this->db->getLastId()%25===0)
   $this->db->query("DELETE FROM `".DB_PREFIX."report_export_log` WHERE date_added < DATE_SUB(NOW(), INTERVAL ".$days." DAY) ORDER BY report_export_log_id ASC LIMIT 500");

		if ($csv) {
			$delimiter = isset($this->delimiters[$this->setting('delimiter')]) ? $this->delimiters[$this->setting('delimiter')] : ',';

			$fp = $this->openOutput($code);

			foreach ($head as $row) {
				fputcsv($fp, array_map(array($this, 'sanitizeCell'), $row), $delimiter, '"', '');
			}

			foreach ($rows as $row) {
				fputcsv($fp, array_map(array($this, 'sanitizeCell'), $row), $delimiter, '"', '');
			}

			fclose($fp);

			exit();
		}

		$this->sendXlsx($code, $head, $rows);
	}

	// Turns the cells into typed Excel cells, writes a minimal .xlsx and ends the request.
	protected function sendXlsx($code, $head, $rows) {
		$all = array_merge($head, $rows);

		$cols = 0;

		foreach ($all as $row) {
			$cols = max($cols, count($row));
		}

		// A column becomes numeric only when every body cell in it is a number or an amount.
		$numeric = array_fill(0, $cols, (bool)$this->setting('excel_numbers'));

		foreach ($rows as $row) {
			for ($i = 0; $i < $cols; $i++) {
				if ($numeric[$i] && isset($row[$i]) && $row[$i] !== '' && $this->parseNumber($row[$i]) === null) {
					$numeric[$i] = false;
				}
			}
		}

		$widths = array_fill(0, $cols, 10);

		$sheet = '';
		$r = 0;

		foreach ($all as $n => $row) {
			$r++;

			$is_head = $n < count($head);

			$sheet .= '<row r="' . $r . '">';

			for ($i = 0; $i < $cols; $i++) {
				$value = isset($row[$i]) ? (string)$row[$i] : '';
				$ref = $this->columnName($i) . $r;

				if ($value === '') {
					continue;
				}

				$number = (!$is_head && $numeric[$i]) ? $this->parseNumber($value) : null;

				// Allow for currency grouping and two displayed decimal places, even when input is ungrouped.
				$display_length = mb_strlen($value, 'UTF-8');
				if ($number !== null && in_array($number['style'], array(3, 4), true)) {
					$whole = explode('.', ltrim($number['value'], '-'))[0];
					$formatted_length = strlen($whole) + intdiv(max(0, strlen($whole) - 1), 3) + 3;
					$formatted_length += ($number['style'] === 4 ? 1 : 0) + ($number['value'][0] === '-' ? 1 : 0);
					$display_length = max($display_length, $formatted_length);
				}
				$widths[$i] = max($widths[$i], min(80, $display_length + 5));

				if ($number !== null) {
					$sheet .= '<c r="' . $ref . '" s="' . $number['style'] . '"><v>' . $number['value'] . '</v></c>';
				} else {
					$sheet .= '<c r="' . $ref . '"' . ($is_head ? ' s="1"' : '') . ' t="inlineStr"><is><t xml:space="preserve">' . $this->xmlText($value) . '</t></is></c>';
				}
			}

			$sheet .= '</row>';
		}

		$last = $this->columnName(max(0, $cols - 1));
		$h = count($head);

		$xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0">';

		if ($h && $this->setting('excel_freeze')) {
			$xml .= '<pane ySplit="' . $h . '" topLeftCell="A' . ($h + 1) . '" activePane="bottomLeft" state="frozen"/>';
		}

		$xml .= '</sheetView></sheetViews><cols>';

		foreach ($widths as $i => $width) {
			$xml .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . $width . '" customWidth="1"/>';
		}

		$xml .= '</cols><sheetData>' . $sheet . '</sheetData>';

		if ($h && $r > $h && $this->setting('excel_filter')) {
			$xml .= '<autoFilter ref="A' . $h . ':' . $last . $r . '"/>';
		}

		$xml .= '</worksheet>';

		$styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><numFmts count="1"><numFmt numFmtId="164" formatCode="&quot;$&quot;#,##0.00"/></numFmts><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FFE8E8E8"/></patternFill></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="5"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/><xf numFmtId="1" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/><xf numFmtId="4" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/><xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';

		$name = $this->fileName($code);

		$sheet_name = $this->xmlText(mb_substr(preg_replace('/[\\\\\/?*\[\]:]+/', ' ', $code), 0, 31));

		$file = $this->zip(array(
			'[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
			'_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
			'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="' . $sheet_name . '" sheetId="1" r:id="rId1"/></sheets></workbook>',
			'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
			'xl/styles.xml' => $styles,
			'xl/worksheets/sheet1.xml' => $xml
		));

		while (ob_get_level()) {
			ob_end_clean();
		}

		header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
		header('Content-Disposition: attachment; filename="' . $name . '.xlsx"');
		header('Content-Length: ' . strlen($file));
		header('Cache-Control: no-store');
		header('X-Content-Type-Options: nosniff');

		echo $file;

		exit();
	}

	// Minimal zip writer (stored, no compression) so the export does not depend on the PHP zip extension.
	protected function zip($files) {
		$time = (int)date('G') << 11 | (int)date('i') << 5 | (int)((int)date('s') / 2);
		$date = ((int)date('Y') - 1980) << 9 | (int)date('n') << 5 | (int)date('j');

		$body = '';
		$central = '';
		$count = 0;

		foreach ($files as $name => $content) {
			$crc = crc32($content);
			$size = strlen($content);
			$length = strlen($name);

			$central .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0, 0, $time, $date, $crc, $size, $size, $length, 0, 0, 0, 0, 0, strlen($body)) . $name;

			$body .= pack('VvvvvvVVVvv', 0x04034b50, 20, 0, 0, $time, $date, $crc, $size, $size, $length, 0) . $name . $content;

			$count++;
		}

		return $body . $central . pack('VvvvvVVv', 0x06054b50, 0, 0, $count, $count, strlen($central), strlen($body), 0);
	}

	// "$1,234.50", "-12", "5" -> number and style (2 whole, 3 decimals, 4 dollars); null when the text is not a number.
	protected function parseNumber($text) {
		$text = trim($text);

		if (!preg_match('/^(-?)\s?(\p{Sc})?\s?(-?)(\d{1,3}(?:,\d{3})+|\d+)(\.\d+)?\s?(\p{Sc})?$/u', $text, $m)) {
			return null;
		}

		$whole = str_replace(',', '', $m[4]);
		$decimals = isset($m[5]) ? $m[5] : '';
		$symbol = $m[2] !== '' ? $m[2] : (isset($m[6]) ? $m[6] : '');
		// Preserve unsupported/mixed currency labels and malformed signs as text.
		if (($symbol !== '' && $symbol !== '$') || ($m[2] !== '' && !empty($m[6])) || ($m[1] !== '' && $m[3] !== '')) {
			return null;
		}

		// plain numbers with a leading zero are part numbers or codes, keep them as text
		if (strpos($m[4], ',') === false && strlen($whole) > 1 && $whole[0] === '0') {
			return null;
		}

		if (strlen(ltrim($whole . str_replace('.', '', $decimals), '0')) > 15) {
			return null;
		}

		$sign = ($m[1] === '-' || $m[3] === '-') ? '-' : '';

		if ($symbol === '$') {
			$style = 4;
		} elseif ($decimals !== '' || $symbol !== '') {
			$style = 3;
		} else {
			$style = 2;
		}

		return array('value' => $sign . $whole . $decimals, 'style' => $style);
	}

	protected function columnName($index) {
		$name = '';

		for ($i = $index + 1; $i > 0; $i = intdiv($i - 1, 26)) {
			$name = chr(65 + (($i - 1) % 26)) . $name;
		}

		return $name;
	}

	protected function xmlText($value) {
		$value = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', (string)$value);
		return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	}

	protected function fileName($code) {
		$name = str_replace(array('{name}', '{report}', '{date}', '{time}', '{user}'), array($code, $code, date('Y-m-d'), date('His'), $this->user->getUserName()), (string)$this->setting('filename'));

		$name = trim(preg_replace('/[^A-Za-z0-9._-]+/', '_', $name), '._');

		return $name === '' ? $code : $name;
	}

	// Cell text can hold visitor-supplied text (names, keywords), so neutralise spreadsheet formulas in CSV files.
	protected function sanitizeCell($value) {
		$value = (string)$value;
		// Preserve ordinary signed numeric data; treat formula-like text consistently in headers/body.
		if (preg_match('/^[+-]?(?:\d+|\d{1,3}(?:,\d{3})+)(?:\.\d+)?$/D', $value)) {
			return $value;
		}
		if (preg_match('/^[\x00-\x20\x{FEFF}]*[=+\-@\x{FF1D}\x{FF0B}\x{FF0D}\x{FF20}]/u', $value) || preg_match('/^[	\r\n]/', $value)) {
			// Excel-facing CSV policy. The tab remains data; XLSX provides explicit text cells.
			return "	" . $value;
		}
		return $value;
	}

	protected function openOutput($code) {
		$name = $this->fileName($code);

		while (ob_get_level()) {
			ob_end_clean();
		}

		header('Content-Type: text/csv; charset=utf-8');
		header('Content-Disposition: attachment; filename="' . $name . '.csv"');
		header('Cache-Control: no-store');
		header('X-Content-Type-Options: nosniff');

		$fp = fopen('php://output', 'w');

		if ($this->setting('bom')) {
			fwrite($fp, "\xEF\xBB\xBF");
		}

		return $fp;
	}

	protected function fail($status, $message) {
		http_response_code($status);

		header('Content-Type: text/plain; charset=utf-8');

		echo $message;

		exit();
	}

	protected function cleanCode($code) {
		return preg_replace('/[^a-z0-9_]/i', '', (string)$code);
	}

}
