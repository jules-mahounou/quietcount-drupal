<?php

declare(strict_types=1);

namespace Drupal\quietcount\Hook;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\quietcount\PageKeyResolver;
use Drupal\quietcount\SiteClock;
use Quietcount\Counter;
use Quietcount\KeySigner;

/**
 * Hook implementations for the Quietcount module.
 */
final class QuietcountHooks {

  use StringTranslationTrait;

  public function __construct(
    private readonly AccountProxyInterface $currentUser,
    private readonly PageKeyResolver $pageKeyResolver,
    private readonly KeySigner $keySigner,
    private readonly Counter $counter,
    private readonly SiteClock $clock,
  ) {}

  /**
   * Implements hook_page_attachments().
   *
   * Adds the beacon that counts the view, with the signed key of the page.
   */
  #[Hook('page_attachments')]
  public function pageAttachments(array &$attachments): void {
    $cacheability = CacheableMetadata::createFromRenderArray($attachments)
      ->addCacheContexts(['user.permissions', 'route', 'url.path']);

    $key = $this->currentUser->hasPermission('skip quietcount counting')
      ? NULL
      : $this->pageKeyResolver->resolve();

    if ($key !== NULL) {
      $endpoint = Url::fromRoute('quietcount.hit')->toString(TRUE);
      $cacheability = $cacheability->merge(CacheableMetadata::createFromObject($endpoint));

      $attachments['#attached']['library'][] = 'quietcount/beacon';
      $attachments['#attached']['drupalSettings']['quietcount'] = [
        'endpoint' => $endpoint->getGeneratedUrl(),
        'key' => $key,
        'signature' => $this->keySigner->sign($key),
      ];
    }

    $cacheability->applyTo($attachments);
  }

  /**
   * Implements hook_cron().
   *
   * Forgets the visitor fingerprints and salts of the past days.
   */
  #[Hook('cron')]
  public function cron(): void {
    $this->counter->purge($this->clock->now());
  }

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help(string $routeName, RouteMatchInterface $routeMatch): ?string {
    if ($routeName !== 'help.page.quietcount') {
      return NULL;
    }

    $output = '<h2>' . $this->t('About') . '</h2>';
    $output .= '<p>' . $this->t('Quietcount counts the views and unique visitors of each page, without cookies and without storing personal data. The most viewed pages are listed in <a href=":report">Reports › Page views</a>.', [
      ':report' => Url::fromRoute('quietcount.report')->toString(),
    ]) . '</p>';
    $output .= '<h2>' . $this->t('How visitors are recognised') . '</h2>';
    $output .= '<p>' . $this->t('A visitor is recognised during one day by a hash of a random daily value, their IP address, their browser and the page. Neither the IP address nor the browser is stored, and the daily value is deleted by cron, so a visitor cannot be followed from one day to the next.') . '</p>';
    $output .= '<h2>' . $this->t('What is not counted') . '</h2>';
    $output .= '<ul>';
    $output .= '<li>' . $this->t('Administration and error pages.') . '</li>';
    $output .= '<li>' . $this->t('Robots that announce themselves, and those that do not run JavaScript.') . '</li>';
    $output .= '<li>' . $this->t('Users with the permission "Not counted in page views".') . '</li>';
    $output .= '</ul>';

    return $output;
  }

}
