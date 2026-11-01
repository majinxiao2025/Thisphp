#!/bin/sh
# 亲点每日备份（服务器本地），装在 /usr/local/sbin/qindian-backup，root 的 crontab 每天 3:30 执行：
#   30 3 * * * /usr/local/sbin/qindian-backup >> /var/log/qindian-backup.log 2>&1
# - 数据库 qindian：每天一份（pg_dump 自定义格式，恢复用 pg_restore）
# - 各项目的 config.local.php 和 /etc/qindian（微信支付密钥等）：每天一份
# - 上传的图片（商家、菜品、评价等）：每周日一份
# 都放在 /var/backups/qindian（只有 root 能读），保留 14 天
# 只在本机，服务器整台出问题时会一起丢，要定期下载或另外同步到别处
# 2026-11-01
set -eu
DIR=/var/backups/qindian
KEEP_DAYS=14
DAY=$(date +%Y%m%d)
umask 077
mkdir -p "$DIR"

runuser -u postgres -- pg_dump -Fc qindian > "$DIR/db-$DAY.dump.tmp"
mv "$DIR/db-$DAY.dump.tmp" "$DIR/db-$DAY.dump"

tar -czf "$DIR/config-$DAY.tar.gz" --ignore-failed-read \
    /www/qindian/api/config.local.php /www/qindian/global_admin/config.local.php \
    /www/qindian/shop_admin/config.local.php /www/qindian/delivery/config.local.php /etc/qindian 2>/dev/null || true

if [ "$(date +%u)" = 7 ]; then
    tar -czf "$DIR/uploads-$DAY.tar.gz.tmp" -C /www/qindian/global_admin/external/static uploads
    mv "$DIR/uploads-$DAY.tar.gz.tmp" "$DIR/uploads-$DAY.tar.gz"
fi

find "$DIR" -type f -mtime +$KEEP_DAYS -delete
echo "$(date '+%F %T') 备份完成 $(du -sh "$DIR" | cut -f1)"
