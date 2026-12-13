<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: debugging help and code review from Claude (Anthropic).
 * Mine: the feature, how the page works and looks, and the business rules; I tested it in the browser.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/** Log out (POST only, so a link on another site cannot log people out). */
require dirname(__DIR__) . '/src/bootstrap.php';
require_post();

Auth::logout();
session_start();          // fresh session just to carry the goodbye message
flash('success', 'You have been logged out.');
redirect('/index.php');
