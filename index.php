<?php
$verify=$_GET['verify']??'';
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>DOS Web</title><link rel="stylesheet" href="css/style.css"></head><body><main id="terminal" aria-label="Terminal DOS"><div id="screen"></div><div id="input-line"><span id="prompt"></span><input id="command" autocomplete="off" autocapitalize="off" spellcheck="false" autofocus></div></main><script>window.VERIFY_TOKEN=<?=json_encode($verify)?>;</script><script src="js/terminal.js"></script></body></html>
