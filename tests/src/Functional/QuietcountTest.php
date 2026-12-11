<?php

declare(strict_types=1);

namespace Drupal\Tests\quietcount\Functional;

use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Quietcount\Hit;

/**
 * Tests the beacon on pages and the report.
 *
 * @group quietcount
 */
#[Group('quietcount')]
#[RunTestsInSeparateProcesses]
final class QuietcountTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['quietcount'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * A public page carries its signed key.
   */
  public function testPublicPageHasTheBeacon(): void {
    $this->drupalGet('user/login');

    $settings = $this->getDrupalSettings()['quietcount'] ?? NULL;
    $this->assertNotNull($settings, 'The beacon is on the page.');
    $this->assertSame('/user/login', $settings['key']);
    $this->assertTrue($this->container->get('quietcount.key_signer')->verify('/user/login', $settings['signature']));
    $this->assertStringEndsWith('/quietcount/hit', $settings['endpoint']);
  }

  /**
   * The page of an entity is counted under its type and id.
   */
  public function testEntityPageIsCountedByIdentifier(): void {
    $account = $this->drupalCreateUser(['access user profiles']);
    $this->drupalLogin($account);
    $this->drupalGet($account->toUrl());

    $this->assertSame('user:' . $account->id(), $this->getDrupalSettings()['quietcount']['key'] ?? NULL);
  }

  /**
   * Administration and error pages are not counted.
   */
  public function testAdminAndErrorPagesHaveNoBeacon(): void {
    $this->drupalLogin($this->drupalCreateUser(['access administration pages']));
    $this->drupalGet('admin/config');
    $this->assertArrayNotHasKey('quietcount', $this->getDrupalSettings());

    $this->drupalLogout();
    $this->drupalGet('this-page-does-not-exist');
    $this->assertSession()->statusCodeEquals(404);
    $this->assertArrayNotHasKey('quietcount', $this->getDrupalSettings());
  }

  /**
   * Users with the "skip" permission are not counted.
   */
  public function testSkipPermission(): void {
    $this->drupalLogin($this->drupalCreateUser(['skip quietcount counting']));
    $this->drupalGet('user/login');

    $this->assertArrayNotHasKey('quietcount', $this->getDrupalSettings());
  }

  /**
   * The report lists the counted pages, for allowed users only.
   */
  public function testReport(): void {
    $account = $this->drupalCreateUser(['view quietcount statistics']);
    $counter = $this->container->get('quietcount.counter');
    $now = $this->container->get('quietcount.clock')->now();
    $browser = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:133.0) Gecko/20100101 Firefox/133.0';
    $counter->record(new Hit('/user/login', '203.0.113.1', $browser, $now));
    $counter->record(new Hit('/user/login', '203.0.113.2', $browser, $now));
    $counter->record(new Hit('user:' . $account->id(), '203.0.113.1', $browser, $now));

    $this->drupalGet('admin/reports/quietcount');
    $this->assertSession()->statusCodeEquals(403);

    $this->drupalLogin($account);
    $this->drupalGet('admin/reports/quietcount');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->linkExists('/user/login');
    $this->assertSession()->linkExists($account->getDisplayName());
    $this->assertSession()->linkExists('All time');

    $this->drupalGet('admin/reports/quietcount', ['query' => ['period' => 'all']]);
    $this->assertSession()->elementTextEquals('css', 'table tbody tr:first-child td:nth-child(2)', '2');
  }

}
