<?php

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Environment;

use OCA\Stackiq\Service\Environment\ProbeAddressGuard;
use PHPUnit\Framework\TestCase;

/**
 * A probe into the cluster is refused: only public https addresses are probed.
 *
 * @spec openspec/changes/environment-uptime-probe/specs/environment-uptime-probe/spec.md#requirement-req-eup-001-an-environment-can-carry-one-http-probe
 */
class ProbeAddressGuardTest extends TestCase {

	private function guard(array $dns): ProbeAddressGuard {
		return new ProbeAddressGuard(resolver: static fn (string $host): array => ($dns[$host] ?? []));
	}//end guard()

	public function testAPublicHttpsHostMayBeProbed(): void {
		$guard = $this->guard(dns: ['zuiddrecht.commonground.nu' => ['145.131.10.20', '2a01:7c8:aaaa::20']]);
		$this->assertNull($guard->refusal(url: 'https://zuiddrecht.commonground.nu/status.php'));
	}//end testAPublicHttpsHostMayBeProbed()

	public function testAProbeIntoTheClusterIsRefused(): void {
		$guard = $this->guard(dns: []);
		$this->assertSame('private address', $guard->refusal(url: 'https://10.0.0.5/status.php'));
		$this->assertSame('private address', $guard->refusal(url: 'https://127.0.0.1/'));
		$this->assertSame('private address', $guard->refusal(url: 'https://169.254.169.254/latest/meta-data'));
		$this->assertSame('private address', $guard->refusal(url: 'https://[::1]/'));
		$this->assertSame('private address', $guard->refusal(url: 'https://[fd00::1]/'));
	}//end testAProbeIntoTheClusterIsRefused()

	public function testAHostThatResolvesInsideIsRefused(): void {
		$guard = $this->guard(dns: ['intern.example.nl' => ['145.131.10.20', '192.168.1.4']]);
		$this->assertSame('private address', $guard->refusal(url: 'https://intern.example.nl/'));
	}//end testAHostThatResolvesInsideIsRefused()

	public function testPlainHttpNeedsThePermission(): void {
		$guard = $this->guard(dns: ['oud.example.nl' => ['145.131.10.21']]);
		$this->assertSame('only https', $guard->refusal(url: 'http://oud.example.nl/'));
		$this->assertNull($guard->refusal(url: 'http://oud.example.nl/', schemes: ['https', 'http']));
	}//end testPlainHttpNeedsThePermission()

	public function testNonsenseAndUnknownHostsAreRefused(): void {
		$guard = $this->guard(dns: []);
		$this->assertSame('not a web address', $guard->refusal(url: 'ftp://example.nl/'));
		$this->assertSame('not a web address', $guard->refusal(url: 'zuiddrecht'));
		$this->assertSame('host does not resolve', $guard->refusal(url: 'https://bestaat-niet.example.nl/'));
	}//end testNonsenseAndUnknownHostsAreRefused()

	public function testTheSystemResolverRefusesALoopbackNameAndAnUnknownOne(): void {
		$guard = new ProbeAddressGuard();
		$this->assertSame('private address', $guard->refusal(url: 'https://localhost/status.php'));
		$this->assertSame('host does not resolve', $guard->refusal(url: 'https://no-such-host.invalid/'));
	}//end testTheSystemResolverRefusesALoopbackNameAndAnUnknownOne()
}//end class
