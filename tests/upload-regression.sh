#!/usr/bin/env bash
set -euo pipefail
repo="$(cd "$(dirname "$0")/.." && pwd)"
tmp="$(mktemp -d)"
pid=""
trap 'if [[ -n "$pid" ]]; then kill "$pid" 2>/dev/null || true; fi; rm -rf "$tmp"' EXIT
export WRITER_TEST_HELPER="$repo/includes/functions.php"
export WRITER_TEST_OUTPUT="$tmp/output"
mkdir "$tmp/output"
cat > "$tmp/index.php" <<'PHP'
<?php
require getenv('WRITER_TEST_HELPER');
header('Content-Type: application/json');
echo json_encode(storeWriterImage($_FILES['image'] ?? [], getenv('WRITER_TEST_OUTPUT'), 'test_', 2 * 1024 * 1024, 200, 200));
PHP
php -r '$i=imagecreatetruecolor(300,100);imagepng($i,$argv[1]);' "$tmp/image.png"
printf 'TRAILING_TEST_MARKER' >> "$tmp/image.png"
printf 'not an image' > "$tmp/invalid.png"
port="${WRITER_TEST_PORT:-18763}"
php -S "127.0.0.1:$port" -t "$tmp" >"$tmp/server.log" 2>&1 &
pid=$!
for i in {1..30}; do
    if curl -sS -o /dev/null "http://127.0.0.1:$port/" 2>/dev/null; then break; fi
    sleep .1
done
kill -0 "$pid"
result="$(curl -fsS -F "image=@$tmp/image.png;filename=untrusted.php" "http://127.0.0.1:$port/")"
php -r '$r=json_decode($argv[1],true); if(!($r["success"]??false)||!preg_match("/^test_[0-9a-f]{32}\\.png$/D",$r["filename"])) exit(1); $p=$argv[2]."/".$r["filename"]; $i=getimagesize($p); if($i[0]!==200||$i[1]!==67||str_contains(file_get_contents($p),"TRAILING_TEST_MARKER")) exit(2);' "$result" "$tmp/output"
result="$(curl -fsS -F "image=@$tmp/invalid.png" "http://127.0.0.1:$port/")"
php -r '$r=json_decode($argv[1],true); if(($r["success"]??null)!==false) exit(1);' "$result"
test "$(find "$tmp/output" -type f | wc -l)" -eq 1
echo 'PASS: image re-encoding, server-generated suffix, resize, trailing marker removed, invalid image rejected'
