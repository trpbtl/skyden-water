<?php
/** Log out (POST only, so a link on another site cannot log people out). */
require dirname(__DIR__) . '/src/bootstrap.php';
require_post();

Auth::logout();
session_start();          // fresh session just to carry the goodbye message
flash('success', 'You have been logged out.');
redirect('/index.php');
