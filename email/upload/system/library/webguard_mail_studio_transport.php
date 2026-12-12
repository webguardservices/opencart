<?php
/**
 * Mail Studio: hands one email to the mail server the store is set to use, with OpenCart's own mail settings.
 * OpenCart's own class keeps neither the answer of the mail server nor the headers for unsubscribing, so this one does.
 *
 * Copyright (C) 2026 WebGuard Services.
 */
class Webguard_Mail_Studio_Transport {
	private $how;
	private $line = null;
	private $said = '';

	// $how: engine, parameter, host, user, password, port, timeout, name
	public function __construct($how) {
		$this->how = $how;
	}

	public function __destruct() {
		$this->close();
	}

	// state: sent, refused (for good), later (try again), server (nothing goes out at all), unsure (it may have gone out).
	private static function answer($state, $kind, $text = '') {
		$text = mb_check_encoding($text, 'UTF-8') ? $text : mb_convert_encoding($text, 'UTF-8', 'Windows-1252');

		return [
			'state' => $state,
			'kind' => $kind,
			'text' => mb_substr(
				trim(preg_replace('/\s+/', ' ', preg_replace('/[\x00-\x1F\x7F]+/', ' ', strip_tags($text)))),
				0,
				220,
				'UTF-8'
			)
		];
	}

	// ---- the email ----

	private static function coded($text) {
		if (preg_match('/^[A-Za-z0-9 .,!?:;_+\/()&\'-]*$/D', $text) && strlen($text) < 60) {
			return $text;
		}

		$out = [];
		$part = '';

		foreach (preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) as $char) {
			if (strlen($part . $char) > 42) {
				$out[] = '=?UTF-8?B?' . base64_encode($part) . '?=';
				$part = '';
			}

			$part .= $char;
		}

		$out[] = '=?UTF-8?B?' . base64_encode($part) . '?=';

		return implode("\r\n ", $out);
	}

	private static function clean($text) {
		return trim(
			preg_replace(
				'/[\x00-\x1F\x7F]+/',
				' ',
				mb_check_encoding($text, 'UTF-8') ? $text : mb_convert_encoding($text, 'UTF-8', 'Windows-1252')
			)
		);
	}

	private static function build($mail, $eol) {
		$boundary = '=_wg' . bin2hex(random_bytes(12));
		$domain = preg_replace('/[^A-Za-z0-9.-]/', '', substr($mail['from'], (int) strrpos($mail['from'], '@') + 1));
		$sender = self::clean($mail['sender']);
		$plain = preg_match('/^[A-Za-z0-9 _-]+$/D', $sender);
		$head = [
			'Date: ' . date('D, d M Y H:i:s O'),
			'From: ' . ($plain ? '"' . $sender . '"' : self::coded($sender)) . ' <' . $mail['from'] . '>',
			'Reply-To: <' . $mail['from'] . '>',
			'Message-ID: <' . bin2hex(random_bytes(16)) . '@' . ($domain !== '' ? $domain : 'localhost') . '>',
			'MIME-Version: 1.0'
		];

		foreach ($mail['headers'] as $name => $value) {
			$head[] = $name . ': ' . self::clean($value);
		}

		$parts = [];

		foreach (['plain' => $mail['text'], 'html' => $mail['html']] as $kind => $text) {
			if ($text !== '') {
				$text = mb_check_encoding($text, 'UTF-8') ? $text : mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
				$parts[] =
					'--' .
					$boundary .
					$eol .
					'Content-Type: text/' .
					$kind .
					'; charset="utf-8"' .
					$eol .
					'Content-Transfer-Encoding: base64' .
					$eol .
					$eol .
					rtrim(chunk_split(base64_encode($text), 76, $eol)) .
					$eol;
			}
		}

		$head[] = 'Content-Type: multipart/alternative; boundary="' . $boundary . '"';

		return [
			str_replace("\r\n", $eol, implode("\r\n", $head)),
			implode('', $parts) . '--' . $boundary . '--' . $eol
		];
	}

	// $mail: from, sender, to, subject, html, text, headers
	public function send($mail) {
		if (!filter_var($mail['from'], FILTER_VALIDATE_EMAIL)) {
			return self::answer('server', 'from');
		}

		if (!filter_var($mail['to'], FILTER_VALIDATE_EMAIL) || strpbrk($mail['to'], "\r\n<>") !== false) {
			return self::answer('refused', 'address');
		}

		$mail['subject'] = self::clean($mail['subject']) !== '' ? self::clean($mail['subject']) : '-';

		if ($this->how['engine'] === 'smtp') {
			return $this->smtp($mail);
		}

		return $this->how['engine'] === 'mail' ? $this->program($mail) : $this->other($mail);
	}

	// ---- the mail program of the server ----

	private function program($mail) {
		if (!function_exists('mail')) {
			return self::answer('server', 'off');
		}

		$eol = version_compare(PHP_VERSION, '8.0', '>=') || substr(PHP_OS, 0, 3) === 'WIN' ? "\r\n" : "\n";
		$built = self::build($mail, $eol);
		$said = '';
		set_error_handler(function ($level, $message) use (&$said) {
			$said = $message;

			return true;
		});

		try {
			ini_set('sendmail_from', $mail['from']);
			$ok = mail(
				$mail['to'],
				str_replace("\r\n", $eol, self::coded($mail['subject'])),
				$built[1],
				$built[0],
				(string) $this->how['parameter']
			);
		} catch (\Throwable $problem) {
			$ok = false;
			$said = $problem->getMessage();
		}

		restore_error_handler();

		return $ok ? self::answer('sent', '') : self::answer('later', 'program', $said);
	}

	// ---- a mail engine another extension brought ----

	private function other($mail) {
		// OpenCart's class ends the whole request when its engine is not there.
		if (!preg_match('/^[a-z0-9_]+$/iD', $this->how['engine']) || !class_exists('Mail\\' . $this->how['engine'])) {
			return self::answer('server', 'setup');
		}

		$said = '';
		set_error_handler(function ($level, $message) use (&$said) {
			$said = $level === E_WARNING || $level === E_USER_WARNING || $level === E_USER_ERROR ? $message : $said;

			return true;
		});

		try {
			$out = new Mail($this->how['engine']);

			foreach (
				[
					'parameter' => 'parameter',
					'smtp_hostname' => 'host',
					'smtp_username' => 'user',
					'smtp_password' => 'password',
					'smtp_port' => 'port',
					'smtp_timeout' => 'timeout'
				]
				as $name => $key
			) {
				$out->$name = $this->how[$key];
			}

			$out->setTo($mail['to']);
			$out->setFrom($mail['from']);
			$out->setSender(self::clean($mail['sender']));
			$out->setSubject($mail['subject']);

			if ($mail['html'] !== '') {
				$out->setHtml($mail['html']);
			}

			$out->setText($mail['text']);
			$out->send();
		} catch (\Throwable $problem) {
			$said = $problem->getMessage() !== '' ? $problem->getMessage() : 'Error';
		}

		restore_error_handler();

		// That class does not say whether the email was taken before it complained.
		return $said === '' ? self::answer('sent', '') : self::answer('unsure', 'unsure', $said);
	}

	// ---- a mail server ----

	private function read() {
		$out = '';

		while (is_resource($this->line) && strlen($out) < 8192 && ($row = @fgets($this->line, 1024)) !== false) {
			$out .= $row;

			if (substr($row, 3, 1) !== '-') {
				break;
			}
		}

		$this->said = $out;

		return (int) substr($out, 0, 3);
	}

	private function say($text) {
		return is_resource($this->line) && @fwrite($this->line, $text . "\r\n") !== false ? $this->read() : 0;
	}

	public function close() {
		if (is_resource($this->line)) {
			@fwrite($this->line, "QUIT\r\n");
			@fclose($this->line);
		}

		$this->line = null;
	}

	private function drop($state, $kind, $text = null) {
		$text = $text === null ? $this->said : $text;

		if (is_resource($this->line)) {
			@fclose($this->line);
		}

		$this->line = null;

		return self::answer($state, $kind, $text);
	}

	private function open() {
		$host = trim((string) $this->how['host']);
		$tls = strtolower(substr($host, 0, 3)) === 'tls';
		$host = $tls ? preg_replace('~^tls(://)?~i', '', $host) : $host;
		$wait = max(3, min(30, (int) $this->how['timeout']));
		$number = 0;
		$text = '';

		if ($host === '' || !(int) $this->how['port']) {
			return self::answer('server', 'setup');
		}

		$this->line = @fsockopen($host, (int) $this->how['port'], $number, $text, $wait);

		if (!$this->line) {
			$this->line = null;

			return self::answer('server', 'connect', $text);
		}

		stream_set_timeout($this->line, $wait);

		if ($this->read() !== 220) {
			return $this->drop('server', 'connect');
		}

		$name = preg_replace('/[^A-Za-z0-9.-]/', '', (string) $this->how['name']);
		$name = $name !== '' ? $name : 'localhost';

		if ($this->say('EHLO ' . $name) !== 250 && $this->say('HELO ' . $name) !== 250) {
			return $this->drop('server', 'connect');
		}

		if ($tls) {
			if ($this->say('STARTTLS') !== 220) {
				return $this->drop('server', 'tls');
			}

			if (@stream_socket_enable_crypto($this->line, true, STREAM_CRYPTO_METHOD_TLS_CLIENT) !== true) {
				return $this->drop('server', 'tls', '');
			}

			if ($this->say('EHLO ' . $name) !== 250) {
				return $this->drop('server', 'tls');
			}
		}

		if ((string) $this->how['user'] !== '' && (string) $this->how['password'] !== '') {
			if (
				$this->say('AUTH LOGIN') !== 334 ||
				$this->say(base64_encode($this->how['user'])) !== 334 ||
				$this->say(base64_encode($this->how['password'])) !== 235
			) {
				return $this->drop('server', 'login');
			}
		}

		return null;
	}

	// What an answer of the mail server means. $about: from, to or data.
	private function meaning($code, $about) {
		$said = strtolower($this->said);
		$soft = $code < 500;
		$part = preg_match('/^\d{3}[ -](\d\.\d{1,3}\.\d{1,3})/', $said, $m) ? $m[1] : '';

		if (!$code) {
			return [$about === 'sent' ? 'unsure' : 'later', $about === 'sent' ? 'unsure' : 'silent'];
		}

		if ($soft) {
			return ['later', strpos($part, '4.2.2') === 0 || $code === 452 ? 'full' : 'busy'];
		}

		if (
			preg_match('/5\.7\.|spam|polic|block|reputation|blacklist|denied|relay|authenticat/', $part . ' ' . $said)
		) {
			return ['refused', $about === 'from' ? 'sender' : 'policy'];
		}

		if ($about === 'from') {
			return ['refused', 'sender'];
		}

		if ($about === 'to') {
			return ['refused', $part === '5.2.2' || $code === 552 ? 'full' : 'mailbox'];
		}

		return ['refused', $code === 552 ? 'size' : 'policy'];
	}

	private function smtp($mail) {
		$fresh = !is_resource($this->line);

		if (!$fresh && $this->say('RSET') !== 250) {
			$this->close();
			$fresh = true;
		}

		if ($fresh) {
			$problem = $this->open();

			if ($problem !== null) {
				return $problem;
			}
		}

		$code = $this->say('MAIL FROM:<' . $mail['from'] . '>');

		if ($code !== 250) {
			$meaning = $this->meaning($code, 'from');

			// Nobody gets anything when the sender is refused.
			return $this->drop($meaning[0] === 'refused' ? 'server' : $meaning[0], $meaning[1]);
		}

		$code = $this->say('RCPT TO:<' . $mail['to'] . '>');

		if ($code !== 250 && $code !== 251) {
			$meaning = $this->meaning($code, 'to');

			return $code ? self::answer($meaning[0], $meaning[1], $this->said) : $this->drop($meaning[0], $meaning[1]);
		}

		$code = $this->say('DATA');

		if ($code !== 354) {
			$meaning = $this->meaning($code, 'data');

			return $this->drop($meaning[0], $meaning[1]);
		}

		$built = self::build($mail, "\r\n");
		$text =
			'To: <' .
			$mail['to'] .
			">\r\nSubject: " .
			self::coded($mail['subject']) .
			"\r\n" .
			$built[0] .
			"\r\n\r\n" .
			$built[1];
		$text = preg_replace('/^\./m', '..', $text);

		foreach (str_split($text, 16384) as $piece) {
			if (@fwrite($this->line, $piece) === false) {
				return $this->drop('later', 'silent', '');
			}
		}

		// From here on the mail server may have taken it, whatever happens to the line.
		$code = $this->say('.');

		if ($code === 250) {
			return self::answer('sent', '');
		}

		$meaning = $this->meaning($code, 'sent');

		return $this->drop($meaning[0], $meaning[1]);
	}
}
