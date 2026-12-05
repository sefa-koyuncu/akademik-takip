<?php
require 'config.php';
yonlendir(empty($_SESSION['kullanici_id']) ? 'giris.php' : 'panel.php');
