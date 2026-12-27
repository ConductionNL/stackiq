<?php

/**
 * Stackiq probe address guard.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\Environment
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Environment;

use Closure;

/**
 * Which URLs a probe may call (design D6): https only unless the probe allows
 * http, and never a host that resolves to a private, loopback, link-local or
 * reserved address, so the probe job cannot be used to reach inside the cluster.
 *
 * @spec openspec/changes/environment-uptime-probe/specs/environment-uptime-probe/spec.md#requirement-req-eup-001-an-environment-can-carry-one-http-probe
 */
class ProbeAddressGuard {

	/**
	 * Resolves a host name to its addresses; gethostbynamel() plus AAAA records when null.
	 *
	 * @var Closure(string): list<string>
	 */
	private readonly Closure $resolver;

	/**
	 * Set the resolver.
	 *
	 * @param Closure(string): list<string>|null $resolver The host resolver, for tests.
	 */
	public function __construct(?Closure $resolver = null) {
		$this->resolver = ($resolver ?? $this->resolve(...));
	}//end __construct()

	/**
	 * Why a URL may not be probed, or null when it may.
	 *
	 * @param string       $url     The probe URL.
	 * @param list<string> $schemes The schemes the probe allows; plain http only when the probe says so.
	 *
	 * @return string|null The refusal, e.g. "only https", "private address".
	 *
	 * @spec openspec/changes/environment-uptime-probe/specs/environment-uptime-probe/spec.md#requirement-req-eup-001-an-environment-can-carry-one-http-probe
	 */
	public function refusal(string $url, array $schemes = ['https']): ?string {
		$parts  = parse_url($url);
		$scheme = strtolower((string) ($parts['scheme'] ?? ''));
		$host   = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));
		if ($host === '' || in_array($scheme, ['https', 'http'], true) === false) {
			return 'not a web address';
		}

		if (in_array($scheme, $schemes, true) === false) {
			return 'only https';
		}

		return $this->addressRefusal(addresses: $this->addressesOf(host: $host));
	}//end refusal()

	/**
	 * The addresses a host stands for: itself when it is an IP address, else what it resolves to.
	 *
	 * @param string $host The host.
	 *
	 * @return list<string> The addresses.
	 */
	private function addressesOf(string $host): array {
		if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
			return [$host];
		}

		return ($this->resolver)($host);
	}//end addressesOf()

	/**
	 * Why the addresses may not be probed, or null when every one is public.
	 *
	 * @param list<string> $addresses The addresses.
	 *
	 * @return string|null The refusal.
	 */
	private function addressRefusal(array $addresses): ?string {
		if ($addresses === []) {
			return 'host does not resolve';
		}

		foreach ($addresses as $address) {
			if ($this->isPublic(address: $address) === false) {
				return 'private address';
			}
		}

		return null;
	}//end addressRefusal()

	/**
	 * Whether an address is public: not private, loopback, link-local or reserved.
	 *
	 * @param string $address An IPv4 or IPv6 address.
	 *
	 * @return bool
	 */
	private function isPublic(string $address): bool {
		$public = filter_var($address, FILTER_VALIDATE_IP, (FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE));
		if ($public === false) {
			return false;
		}

		// FILTER_FLAG_NO_RES_RANGE leaves IPv6 link-local and unique-local through on older PHP.
		return preg_match('/^(fe[89ab][0-9a-f]:|f[cd][0-9a-f]{2}:)/i', $address) !== 1;
	}//end isPublic()

	/**
	 * The A and AAAA addresses of a host.
	 *
	 * @param string $host The host name.
	 *
	 * @return list<string>
	 */
	private function resolve(string $host): array {
		$found = gethostbynamel($host);
		if ($found === false) {
			$found = [];
		}

		return array_merge($found, $this->ipv6Addresses(host: $host));
	}//end resolve()

	/**
	 * The IPv6 addresses a host resolves to.
	 *
	 * @param string $host The host name
	 *
	 * @return array<int,string> The AAAA addresses, empty when the lookup fails
	 */
	private function ipv6Addresses(string $host): array {
		$records = dns_get_record($host, DNS_AAAA);
		if ($records === false) {
			return [];
		}

		$addresses = [];
		foreach ($records as $record) {
			if (is_string($record['ipv6'] ?? null) === true) {
				$addresses[] = $record['ipv6'];
			}
		}

		return $addresses;
	}//end ipv6Addresses()
}//end class
