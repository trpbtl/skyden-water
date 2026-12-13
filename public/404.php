<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: debugging help and code review from Claude (Anthropic).
 * Mine: the feature, how the page works and looks, and the business rules; I tested it in the browser.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/** Shown for missing pages and for anything outside what visitors may open. */
require dirname(__DIR__) . '/src/bootstrap.php';
not_found('That page does not exist. It may have moved, or the link is wrong.');
