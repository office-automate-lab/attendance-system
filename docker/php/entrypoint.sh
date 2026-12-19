#!/bin/sh
# コンテナ起動時の準備: 依存パッケージ → DB 定義と初期データ → (任意) サンプルデータ
set -e
cd /var/www/html

if [ ! -f vendor/autoload.php ]; then
  echo "[app] composer install ..."
  composer install --no-interaction --prefer-dist --no-progress
fi

php bin/migrate.php
if [ "${AUTO_SEED:-0}" = "1" ]; then
  php bin/seed.php --if-empty
fi

# root で動いた上の処理のあとに、Web サーバー (www-data) がログを書けるようにする
mkdir -p storage/logs
chown -R www-data:www-data storage 2>/dev/null || true
chmod -R ug+rwX storage 2>/dev/null || true

exec docker-php-entrypoint "$@"
