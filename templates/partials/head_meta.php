<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: debugging help and code review from Claude (Anthropic).
 * Mine: the feature, how the page works and looks, and the business rules; I tested it in the browser.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/**
 * Shared <head> tags for phones: iPhone/iPad (Safari) and Android (Chrome, Samsung Internet).
 *  - viewport-fit=cover lets the page use the whole screen on phones with a notch; the CSS
 *    keeps content clear of it with env(safe-area-inset-*).
 *  - theme-color tints the browser bar to match light or dark mode.
 *  - the manifest and touch icon let people "Add to Home Screen" and open Skyden like an app.
 */
?>
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="color-scheme" content="light dark">
<?php if (current_theme() === 'auto'): ?>
  <meta name="theme-color" content="#f6f6f3" media="(prefers-color-scheme: light)">
  <meta name="theme-color" content="#0b0b0b" media="(prefers-color-scheme: dark)">
<?php else: ?>
  <meta name="theme-color" content="<?= current_theme() === 'dark' ? '#0b0b0b' : '#f6f6f3' ?>">
<?php endif; ?>
  <meta name="format-detection" content="telephone=no">
  <meta name="mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-title" content="<?= h(Settings::get('store_name')) ?>">
  <meta name="apple-mobile-web-app-status-bar-style" content="default">
  <link rel="manifest" href="<?= h(url('/manifest.json')) ?>">
  <link rel="icon" href="<?= h(url('/assets/img/mark.png')) ?>" type="image/png" sizes="64x64">
  <link rel="icon" href="<?= h(url('/assets/img/icons/icon-192.png')) ?>" type="image/png" sizes="192x192">
  <link rel="apple-touch-icon" href="<?= h(url('/assets/img/icons/apple-touch-icon.png')) ?>">
