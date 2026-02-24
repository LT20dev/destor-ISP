<?php
// logout.php

require_once 'config/database.php';
require_once 'includes/auth.php';

$db = (new Database())->getConnection();
$auth = new Auth($db);

$auth->logout();

header('Location: index.php');
exit();
?>