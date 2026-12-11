/**
 * @file
 * Sends one page view to the site, once the page is loaded.
 *
 * Runs in the browser, so pages served from a cache are counted too. Robots
 * that do not run JavaScript are not counted.
 */
((drupalSettings) => {
  const settings = drupalSettings.quietcount;
  if (!settings || !navigator.sendBeacon) {
    return;
  }

  navigator.sendBeacon(
    settings.endpoint,
    new URLSearchParams({ key: settings.key, signature: settings.signature }),
  );
})(drupalSettings);
