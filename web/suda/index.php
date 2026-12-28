<?php
include_once __DIR__.'/_common.php';
header('Cache-Control: no-cache');
$ver = @filemtime(__DIR__.'/app.js');
?><!doctype html>
<html lang="ko">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1,viewport-fit=cover">
<meta name="theme-color" content="#F1F6F2">
<title>분양수다</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Jua&family=Noto+Sans+KR:wght@400;500;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="./app.css?v=<?php echo $ver; ?>">
</head>
<body>
<div id="app"></div>
<div id="toast" role="status" aria-live="polite"></div>
<script src="/socket.io/socket.io.js"></script>
<script src="./app.js?v=<?php echo $ver; ?>"></script>
</body>
</html>
