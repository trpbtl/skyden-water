<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: debugging help and code review from Claude (Anthropic).
 * Mine: the feature, how the page works and looks, and the business rules; I tested it in the browser.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
 /** Shown when something unexpected fails. No technical details are shown to visitors. */ ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Something went wrong</title>
  <link rel="stylesheet" href="<?= htmlspecialchars(url('/assets/css/style.css')) ?>">
</head>
<body>
<main class="container narrow center-page">
  <h1>Something went wrong on our side</h1>
  <p>Your last action may not have been saved. Please go back and try again in a moment.</p>
  <p><a class="btn" href="<?= htmlspecialchars(url('/index.php')) ?>">Back to the shop</a></p>
</main>
</body>
</html>
