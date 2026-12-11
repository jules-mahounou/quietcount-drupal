<?php

declare(strict_types=1);

namespace Drupal\Tests\quietcount\Kernel;

use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tests the endpoint that receives the page views.
 *
 * @group quietcount
 */
#[Group('quietcount')]
#[RunTestsInSeparateProcesses]
final class HitControllerTest extends KernelTestBase {

  private const BROWSER = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:133.0) Gecko/20100101 Firefox/133.0';

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'quietcount'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['system']);
    $this->installEntitySchema('user');
    $this->installSchema('quietcount', ['quietcount_daily', 'quietcount_seen', 'quietcount_salt']);
  }

  /**
   * A signed key from a browser is counted.
   */
  public function testSignedKeyIsCounted(): void {
    $response = $this->postHit('/about', $this->sign('/about'));

    $this->assertSame(Response::HTTP_NO_CONTENT, $response->getStatusCode());
    $this->assertSame(1, $this->views('/about'));
  }

  /**
   * The same visitor twice is one visitor and two views.
   */
  public function testSameVisitorIsCountedOnce(): void {
    $this->postHit('/about', $this->sign('/about'));
    $this->postHit('/about', $this->sign('/about'));

    $stats = $this->container->get('quietcount.counter')->stats('/about');
    $this->assertSame(2, $stats->views);
    $this->assertSame(1, $stats->visitors);
  }

  /**
   * A key with a wrong signature is refused.
   */
  public function testWrongSignatureIsRefused(): void {
    $response = $this->postHit('/made-up', $this->sign('/about'));

    $this->assertSame(Response::HTTP_BAD_REQUEST, $response->getStatusCode());
    $this->assertSame(0, $this->views('/made-up'));
  }

  /**
   * A request without key nor signature is refused.
   */
  public function testMissingKeyIsRefused(): void {
    $response = $this->handle(Request::create('/quietcount/hit', 'POST'));

    $this->assertSame(Response::HTTP_BAD_REQUEST, $response->getStatusCode());
  }

  /**
   * Robots are not counted.
   */
  public function testRobotsAreNotCounted(): void {
    $response = $this->postHit('/about', $this->sign('/about'), 'Googlebot/2.1 (+http://www.google.com/bot.html)');

    $this->assertSame(Response::HTTP_NO_CONTENT, $response->getStatusCode());
    $this->assertSame(0, $this->views('/about'));
  }

  /**
   * Only POST is accepted.
   */
  public function testGetIsNotAllowed(): void {
    $response = $this->handle(Request::create('/quietcount/hit', 'GET', [
      'key' => '/about',
      'signature' => $this->sign('/about'),
    ]));

    $this->assertSame(Response::HTTP_METHOD_NOT_ALLOWED, $response->getStatusCode());
  }

  /**
   * Posts a hit as a browser would.
   */
  private function postHit(string $key, string $signature, string $userAgent = self::BROWSER): Response {
    return $this->handle(Request::create(
      '/quietcount/hit',
      'POST',
      ['key' => $key, 'signature' => $signature],
      server: ['HTTP_USER_AGENT' => $userAgent, 'REMOTE_ADDR' => '203.0.113.1'],
    ));
  }

  /**
   * Handles a request through the whole Drupal kernel.
   */
  private function handle(Request $request): Response {
    return $this->container->get('http_kernel')->handle($request);
  }

  /**
   * Signs a key as the pages of the site do.
   */
  private function sign(string $key): string {
    return $this->container->get('quietcount.key_signer')->sign($key);
  }

  /**
   * Returns the number of views of a page.
   */
  private function views(string $key): int {
    return $this->container->get('quietcount.counter')->stats($key)->views;
  }

}
