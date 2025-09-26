<?php
session_start();
session_destroy();
header("Location: /Epistome/public/login.php");
exit();
