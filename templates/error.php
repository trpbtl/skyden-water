<?php /** Shown when something unexpected fails. No technical details are shown to visitors. */ ?>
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
