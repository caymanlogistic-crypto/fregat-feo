# Доступ агента к GPS-архиву

Скрипт `map_files/tools/gps_agent.php` рассчитан на PHP 8.4+ с расширением `pdo_mysql` и запускается по SSH. Он использует штатное серверное подключение FREGAT. Запросы к `tracker_log` выполняются в транзакции только для чтения.

## Настройка ключа

После штатной доставки PHP-файла добавьте публичный SSH-ключ агента в `authorized_keys` с ограничением команды. Привяжите к этому ключу клиентский SSH-алиас `fregat-gps-agent` на том же сервере, что `fregat-map`. [Руководство OpenSSH по ограничениям ключа](https://man.openbsd.org/sshd.8#AUTHORIZED_KEYS_FILE_FORMAT)

~~~text
restrict,command="/usr/bin/php8.4 /home/s/spugovxsim/public_html/fregat/feo/map_files/tools/gps_agent.php ssh" <публичный SSH-ключ агента>
~~~

## Команды агента

~~~bash
ssh -T fregat-gps-agent check
ssh -T fregat-gps-agent schema
ssh -T fregat-gps-agent "page 0 1000" > tracker_log-page.ndjson
ssh -T fregat-gps-agent export > tracker_log.ndjson
~~~

`check` возвращает `has_rows` со значением 0 или 1. `schema` показывает столбцы, типы и другие сведения из `SHOW FULL COLUMNS`. Команда `export` отдаёт все строки и столбцы потоком NDJSON. Первая строка содержит массив `columns`, каждая строка результата представлена массивом `row` в том же порядке, завершает поток объект `rows` с числом выгруженных строк. Значения с байтами вне UTF-8 представлены объектом `{"base64":"…"}`. Принимайте файл как полную выгрузку при коде выхода 0 и наличии завершающего объекта `rows`.


Команда `page <after-id> [limit]` возвращает до 10 000 строк в порядке возрастания `id`. Начните с `page 0` и передавайте `id` последней строки в следующую команду. Пустая страница завершает обход. Новые строки могут добавляться между запросами.