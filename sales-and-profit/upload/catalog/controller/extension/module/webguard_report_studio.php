<?php
/**
 * Report Studio: the address a hosting account calls to send scheduled reports. It answers only to the store's own key.
 *
 * Copyright (C) 2026 WebGuard Services.
 */
class ControllerExtensionModuleWebguardReportStudio extends Controller {
	public function index() {
		$key =
			isset($this->request->get['key']) && is_string($this->request->get['key'])
				? $this->request->get['key']
				: '';
		$own = (string) $this->config->get('module_webguard_report_studio_cron');

		$this->response->addHeader('Content-Type: text/plain; charset=utf-8');
		$this->response->addHeader('Cache-Control: no-store');

		if (strlen($own) !== 32 || !hash_equals($own, $key)) {
			$this->response->addHeader($this->request->server['SERVER_PROTOCOL'] . ' 404 Not Found');
			$this->response->setOutput('Not found');

			return;
		}

		$language = new Language('en-gb');
		$_ = [];
		$file = dirname(DIR_APPLICATION) . '/admin/language/en-gb/extension/module/webguard_report_studio.php';

		// The admin folder may have another name. Then the plain column names are used.
		if (is_file($file)) {
			require $file;
		}

		Webguard_Report_Studio::clock($this->db);
		$studio = new Webguard_Report_Studio($this->registry);
		$studio->facts()->tables();
		$studio->facts()->state('cron', time());

		for ($i = 0; $i < 20 && !$studio->facts()->look(); $i++);
		$done = $studio->sendDue(function ($definition) use ($_) {
			$out = [isset($_['by_' . $definition['by']]) ? $_['by_' . $definition['by']] : ucfirst($definition['by'])];

			foreach ($definition['columns'] as $id) {
				$out[] = isset($_['column_' . $id]) ? $_['column_' . $id] : ucfirst($id);
			}

			return $out;
		});

		$this->response->setOutput('Sent ' . $done['sent'] . ', failed ' . $done['failed']);
	}
}
