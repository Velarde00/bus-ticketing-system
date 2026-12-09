<?php
require_once __DIR__ . '/../includes/auth.php';
require_role('PASSENGER');

redirect('passenger/dashboard.php');
