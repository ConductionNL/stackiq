<?php

/**
 * A one-shot SMTP server on localhost for tests that send a real message.
 *
 * Usage: php fake-smtp-server.php <transcript-file>
 * It listens on 127.0.0.1 on a free port, prints that port on its first output line,
 * answers one SMTP session with success codes (no STARTTLS, no AUTH offered) and
 * writes every line the client sent to the transcript file. It stops after QUIT,
 * when the client disconnects, or after 10 seconds.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Support
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

$transcript = ($argv[1] ?? '');
$server = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
if ($server === false || $transcript === '') {
	fwrite(STDERR, "cannot listen: $errstr\n");
	exit(1);
}

$name = (string)stream_socket_get_name($server, false);
fwrite(STDOUT, substr($name, (strrpos($name, ':') + 1)) . "\n");
fflush(STDOUT);

$client = @stream_socket_accept($server, 10);
if ($client === false) {
	exit(2);
}

stream_set_timeout($client, 10);
$lines = [];
$inData = false;
fwrite($client, "220 fake.test ESMTP\r\n");
while (($line = fgets($client)) !== false) {
	$line = rtrim($line, "\r\n");
	$lines[] = $line;
	if ($inData === true) {
		if ($line === '.') {
			$inData = false;
			fwrite($client, "250 2.0.0 queued\r\n");
		}

		continue;
	}

	$verb = strtoupper(substr($line, 0, 4));
	if ($verb === 'EHLO') {
		fwrite($client, "250-fake.test\r\n250 8BITMIME\r\n");
	} else if ($verb === 'DATA') {
		$inData = true;
		fwrite($client, "354 go ahead\r\n");
	} else if ($verb === 'QUIT') {
		fwrite($client, "221 bye\r\n");
		break;
	} else {
		fwrite($client, "250 ok\r\n");
	}
}//end while

fclose($client);
file_put_contents($transcript, implode("\n", $lines));
