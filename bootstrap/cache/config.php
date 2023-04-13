<?php return array (
  'app' => 
  array (
<<<<<<< HEAD
    'name' => 'BO SETBC',
    'fullname' => 'Système d\'enregistrement des transactions bord champ',
    'devise' => 'XOF',
    'env' => 'local',
    'debug' => true,
    'url' => 'http://localhost',
=======
    'name' => 'SETBC',
    'fullname' => 'Système d\'enregistrement des transactions bord champ',
    'devise' => 'FCFA',
    'env' => 'production',
    'debug' => true,
    'url' => 'http://setbc.ci',
>>>>>>> 2fa7fcf (initial commit)
    'asset_url' => NULL,
    'timezone' => 'UTC',
    'locale' => 'fr',
    'fallback_locale' => 'en',
    'faker_locale' => 'en_US',
<<<<<<< HEAD
    'key' => 'base64:RmLEQ1pgJv9BJUm0jOFA2LHx82O/NtIetlh7deA3tSE=',
=======
    'key' => 'base64:M2/Hl56POeBWoAyVOTsdAucPDD/wCQuruexqYNDw5ec=',
>>>>>>> 2fa7fcf (initial commit)
    'cipher' => 'AES-256-CBC',
    'providers' => 
    array (
      0 => 'Illuminate\\Auth\\AuthServiceProvider',
      1 => 'Illuminate\\Broadcasting\\BroadcastServiceProvider',
      2 => 'Illuminate\\Bus\\BusServiceProvider',
      3 => 'Illuminate\\Cache\\CacheServiceProvider',
      4 => 'Illuminate\\Foundation\\Providers\\ConsoleSupportServiceProvider',
      5 => 'Illuminate\\Cookie\\CookieServiceProvider',
      6 => 'Illuminate\\Database\\DatabaseServiceProvider',
      7 => 'Illuminate\\Encryption\\EncryptionServiceProvider',
      8 => 'Illuminate\\Filesystem\\FilesystemServiceProvider',
      9 => 'Illuminate\\Foundation\\Providers\\FoundationServiceProvider',
      10 => 'Illuminate\\Hashing\\HashServiceProvider',
      11 => 'Illuminate\\Mail\\MailServiceProvider',
      12 => 'Illuminate\\Notifications\\NotificationServiceProvider',
      13 => 'Illuminate\\Pagination\\PaginationServiceProvider',
      14 => 'Illuminate\\Pipeline\\PipelineServiceProvider',
      15 => 'Illuminate\\Queue\\QueueServiceProvider',
      16 => 'Illuminate\\Redis\\RedisServiceProvider',
      17 => 'Illuminate\\Auth\\Passwords\\PasswordResetServiceProvider',
      18 => 'Illuminate\\Session\\SessionServiceProvider',
      19 => 'Illuminate\\Translation\\TranslationServiceProvider',
      20 => 'Illuminate\\Validation\\ValidationServiceProvider',
      21 => 'Illuminate\\View\\ViewServiceProvider',
      22 => 'Barryvdh\\DomPDF\\ServiceProvider',
      23 => 'SimpleSoftwareIO\\QrCode\\QrCodeServiceProvider',
      24 => 'Maatwebsite\\Excel\\ExcelServiceProvider',
      25 => 'Panelys\\Push\\Providers\\PushServiceProvider',
      26 => 'Panelys\\Sms\\Providers\\SmsServiceProvider',
      27 => 'App\\Providers\\AppServiceProvider',
      28 => 'App\\Providers\\AuthServiceProvider',
      29 => 'App\\Providers\\EventServiceProvider',
      30 => 'App\\Providers\\HorizonServiceProvider',
      31 => 'App\\Providers\\RouteServiceProvider',
      32 => 'App\\Providers\\TelescopeServiceProvider',
    ),
    'aliases' => 
    array (
      'App' => 'Illuminate\\Support\\Facades\\App',
      'Arr' => 'Illuminate\\Support\\Arr',
      'Artisan' => 'Illuminate\\Support\\Facades\\Artisan',
      'Auth' => 'Illuminate\\Support\\Facades\\Auth',
      'Blade' => 'Illuminate\\Support\\Facades\\Blade',
      'Broadcast' => 'Illuminate\\Support\\Facades\\Broadcast',
      'Bus' => 'Illuminate\\Support\\Facades\\Bus',
      'Cache' => 'Illuminate\\Support\\Facades\\Cache',
      'Config' => 'Illuminate\\Support\\Facades\\Config',
      'Cookie' => 'Illuminate\\Support\\Facades\\Cookie',
      'Crypt' => 'Illuminate\\Support\\Facades\\Crypt',
      'Date' => 'Illuminate\\Support\\Facades\\Date',
      'DB' => 'Illuminate\\Support\\Facades\\DB',
      'Eloquent' => 'Illuminate\\Database\\Eloquent\\Model',
      'Event' => 'Illuminate\\Support\\Facades\\Event',
      'File' => 'Illuminate\\Support\\Facades\\File',
      'Gate' => 'Illuminate\\Support\\Facades\\Gate',
      'Hash' => 'Illuminate\\Support\\Facades\\Hash',
      'Http' => 'Illuminate\\Support\\Facades\\Http',
      'Lang' => 'Illuminate\\Support\\Facades\\Lang',
      'Log' => 'Illuminate\\Support\\Facades\\Log',
      'Mail' => 'Illuminate\\Support\\Facades\\Mail',
      'Notification' => 'Illuminate\\Support\\Facades\\Notification',
      'Password' => 'Illuminate\\Support\\Facades\\Password',
      'Queue' => 'Illuminate\\Support\\Facades\\Queue',
      'RateLimiter' => 'Illuminate\\Support\\Facades\\RateLimiter',
      'Redirect' => 'Illuminate\\Support\\Facades\\Redirect',
      'Redis' => 'Illuminate\\Support\\Facades\\Redis',
      'Request' => 'Illuminate\\Support\\Facades\\Request',
      'Response' => 'Illuminate\\Support\\Facades\\Response',
      'Route' => 'Illuminate\\Support\\Facades\\Route',
      'Schema' => 'Illuminate\\Support\\Facades\\Schema',
      'Session' => 'Illuminate\\Support\\Facades\\Session',
      'Storage' => 'Illuminate\\Support\\Facades\\Storage',
      'Str' => 'Illuminate\\Support\\Str',
      'URL' => 'Illuminate\\Support\\Facades\\URL',
      'Validator' => 'Illuminate\\Support\\Facades\\Validator',
      'View' => 'Illuminate\\Support\\Facades\\View',
      'Excel' => 'Maatwebsite\\Excel\\Facades\\Excel',
      'PDF' => 'Barryvdh\\DomPDF\\Facade',
      'QrCode' => 'SimpleSoftwareIO\\QrCode\\Facades\\QrCode',
      'PanelysPush' => 'Panelys\\Push\\Facades\\Push',
      'Sms' => 'Panelys\\Sms\\Facades\\Sms',
    ),
  ),
  'auth' => 
  array (
    'defaults' => 
    array (
      'guard' => 'web',
      'passwords' => 'users',
    ),
    'guards' => 
    array (
      'web' => 
      array (
        'driver' => 'session',
        'provider' => 'users',
      ),
      'api' => 
      array (
        'driver' => 'passport',
        'provider' => 'users',
      ),
      'sanctum' => 
      array (
        'driver' => 'sanctum',
        'provider' => NULL,
      ),
    ),
    'providers' => 
    array (
      'users' => 
      array (
        'driver' => 'eloquent',
        'model' => 'App\\Models\\User',
      ),
    ),
    'passwords' => 
    array (
      'users' => 
      array (
        'provider' => 'users',
        'table' => 'password_resets',
        'expire' => 60,
        'throttle' => 60,
      ),
    ),
    'password_timeout' => 10800,
  ),
  'authentication-log' => 
  array (
    'table_name' => 'authentication_log',
    'db_connection' => NULL,
    'events' => 
    array (
      'login' => 'Illuminate\\Auth\\Events\\Login',
      'failed' => 'Illuminate\\Auth\\Events\\Failed',
      'logout' => 'Illuminate\\Auth\\Events\\Logout',
      'logout-other-devices' => 'Illuminate\\Auth\\Events\\OtherDeviceLogout',
    ),
    'notifications' => 
    array (
      'new-device' => 
      array (
        'enabled' => false,
        'location' => false,
        'template' => 'Rappasoft\\LaravelAuthenticationLog\\Notifications\\NewDevice',
      ),
      'failed-login' => 
      array (
        'enabled' => false,
        'location' => false,
        'template' => 'Rappasoft\\LaravelAuthenticationLog\\Notifications\\FailedLogin',
      ),
    ),
    'purge' => 365,
  ),
  'broadcasting' => 
  array (
    'default' => 'log',
    'connections' => 
    array (
      'pusher' => 
      array (
        'driver' => 'pusher',
        'key' => '',
        'secret' => '',
        'app_id' => '',
        'options' => 
        array (
          'cluster' => 'mt1',
          'useTLS' => true,
        ),
      ),
      'ably' => 
      array (
        'driver' => 'ably',
        'key' => NULL,
      ),
      'redis' => 
      array (
        'driver' => 'redis',
        'connection' => 'default',
      ),
      'log' => 
      array (
        'driver' => 'log',
      ),
      'null' => 
      array (
        'driver' => 'null',
      ),
    ),
  ),
  'cache' => 
  array (
    'default' => 'file',
    'stores' => 
    array (
      'apc' => 
      array (
        'driver' => 'apc',
      ),
      'array' => 
      array (
        'driver' => 'array',
        'serialize' => false,
      ),
      'database' => 
      array (
        'driver' => 'database',
        'table' => 'cache',
        'connection' => NULL,
        'lock_connection' => NULL,
      ),
      'file' => 
      array (
        'driver' => 'file',
<<<<<<< HEAD
        'path' => 'C:\\laragon\\www\\setbc-backend\\storage\\framework/cache/data',
=======
        'path' => '/home/setbc.ci/public_html/storage/framework/cache/data',
>>>>>>> 2fa7fcf (initial commit)
      ),
      'memcached' => 
      array (
        'driver' => 'memcached',
        'persistent_id' => NULL,
        'sasl' => 
        array (
          0 => NULL,
          1 => NULL,
        ),
        'options' => 
        array (
        ),
        'servers' => 
        array (
          0 => 
          array (
            'host' => '127.0.0.1',
            'port' => 11211,
            'weight' => 100,
          ),
        ),
      ),
      'redis' => 
      array (
        'driver' => 'redis',
        'connection' => 'cache',
        'lock_connection' => 'default',
      ),
      'dynamodb' => 
      array (
        'driver' => 'dynamodb',
        'key' => '',
        'secret' => '',
        'region' => 'us-east-1',
        'table' => 'cache',
        'endpoint' => NULL,
      ),
      'octane' => 
      array (
        'driver' => 'octane',
      ),
    ),
<<<<<<< HEAD
    'prefix' => 'bo_setbc_cache',
=======
    'prefix' => 'setbc_cache',
>>>>>>> 2fa7fcf (initial commit)
  ),
  'cors' => 
  array (
    'paths' => 
    array (
      0 => 'api/*',
      1 => 'sanctum/csrf-cookie',
    ),
    'allowed_methods' => 
    array (
      0 => '*',
    ),
    'allowed_origins' => 
    array (
      0 => '*',
    ),
    'allowed_origins_patterns' => 
    array (
    ),
    'allowed_headers' => 
    array (
      0 => '*',
    ),
    'exposed_headers' => 
    array (
    ),
    'max_age' => 0,
    'supports_credentials' => false,
  ),
  'database' => 
  array (
    'default' => 'mysql',
    'connections' => 
    array (
      'sqlite' => 
      array (
        'driver' => 'sqlite',
        'url' => NULL,
<<<<<<< HEAD
        'database' => 'setbc-test',
=======
        'database' => 'setbc_ci',
>>>>>>> 2fa7fcf (initial commit)
        'prefix' => '',
        'foreign_key_constraints' => true,
      ),
      'mysql' => 
      array (
        'driver' => 'mysql',
        'url' => NULL,
<<<<<<< HEAD
        'host' => '127.0.0.1',
        'port' => '3306',
        'database' => 'setbc-test',
        'username' => 'root',
        'password' => '',
=======
        'host' => 'localhost',
        'port' => '3306',
        'database' => 'setbc_ci',
        'username' => 'setbc_ci',
        'password' => 'P5dIF8CkW6SPB48',
>>>>>>> 2fa7fcf (initial commit)
        'unix_socket' => '',
        'charset' => 'utf8mb4',
        'collation' => 'utf8mb4_unicode_ci',
        'prefix' => '',
        'prefix_indexes' => true,
        'strict' => true,
        'engine' => NULL,
        'options' => 
        array (
        ),
      ),
      'pgsql' => 
      array (
        'driver' => 'pgsql',
        'url' => NULL,
<<<<<<< HEAD
        'host' => '127.0.0.1',
        'port' => '3306',
        'database' => 'setbc-test',
        'username' => 'root',
        'password' => '',
=======
        'host' => 'localhost',
        'port' => '3306',
        'database' => 'setbc_ci',
        'username' => 'setbc_ci',
        'password' => 'P5dIF8CkW6SPB48',
>>>>>>> 2fa7fcf (initial commit)
        'charset' => 'utf8',
        'prefix' => '',
        'prefix_indexes' => true,
        'schema' => 'public',
        'sslmode' => 'prefer',
      ),
      'sqlsrv' => 
      array (
        'driver' => 'sqlsrv',
        'url' => NULL,
<<<<<<< HEAD
        'host' => '127.0.0.1',
        'port' => '3306',
        'database' => 'setbc-test',
        'username' => 'root',
        'password' => '',
=======
        'host' => 'localhost',
        'port' => '3306',
        'database' => 'setbc_ci',
        'username' => 'setbc_ci',
        'password' => 'P5dIF8CkW6SPB48',
>>>>>>> 2fa7fcf (initial commit)
        'charset' => 'utf8',
        'prefix' => '',
        'prefix_indexes' => true,
      ),
    ),
    'migrations' => 'migrations',
    'redis' => 
    array (
      'client' => 'phpredis',
      'options' => 
      array (
        'cluster' => 'redis',
<<<<<<< HEAD
        'prefix' => 'bo_setbc_database_',
=======
        'prefix' => 'setbc_database_',
>>>>>>> 2fa7fcf (initial commit)
      ),
      'default' => 
      array (
        'url' => NULL,
        'host' => '127.0.0.1',
        'password' => NULL,
        'port' => '6379',
        'database' => '0',
      ),
      'cache' => 
      array (
        'url' => NULL,
        'host' => '127.0.0.1',
        'password' => NULL,
        'port' => '6379',
        'database' => '1',
      ),
      'horizon' => 
      array (
        'url' => NULL,
        'host' => '127.0.0.1',
        'password' => NULL,
        'port' => '6379',
        'database' => '0',
        'options' => 
        array (
<<<<<<< HEAD
          'prefix' => 'bo_setbc_horizon:',
=======
          'prefix' => 'setbc_horizon:',
>>>>>>> 2fa7fcf (initial commit)
        ),
      ),
    ),
  ),
  'dompdf' => 
  array (
    'show_warnings' => false,
    'orientation' => 'portrait',
    'convert_entities' => true,
    'defines' => 
    array (
<<<<<<< HEAD
      'font_dir' => 'C:\\laragon\\www\\setbc-backend\\storage\\fonts',
      'font_cache' => 'C:\\laragon\\www\\setbc-backend\\storage\\fonts',
      'temp_dir' => 'C:\\Users\\CC3AF~1.NGU\\AppData\\Local\\Temp',
      'chroot' => 'C:\\laragon\\www\\setbc-backend',
=======
      'font_dir' => '/home/setbc.ci/public_html/storage/fonts',
      'font_cache' => '/home/setbc.ci/public_html/storage/fonts',
      'temp_dir' => '/tmp',
      'chroot' => '/home/setbc.ci/public_html',
>>>>>>> 2fa7fcf (initial commit)
      'enable_font_subsetting' => false,
      'pdf_backend' => 'CPDF',
      'default_media_type' => 'screen',
      'default_paper_size' => 'a4',
      'default_font' => 'serif',
      'dpi' => 96,
      'enable_php' => false,
      'enable_javascript' => true,
      'enable_remote' => true,
      'font_height_ratio' => 1.1,
      'enable_html5_parser' => false,
      'DOMPDF_ENABLE_PHP' => true,
    ),
  ),
  'excel' => 
  array (
    'exports' => 
    array (
      'chunk_size' => 1000,
      'pre_calculate_formulas' => false,
      'strict_null_comparison' => false,
      'csv' => 
      array (
        'delimiter' => ',',
        'enclosure' => '"',
        'line_ending' => '
',
        'use_bom' => false,
        'include_separator_line' => false,
        'excel_compatibility' => false,
        'output_encoding' => '',
      ),
      'properties' => 
      array (
        'creator' => '',
        'lastModifiedBy' => '',
        'title' => '',
        'description' => '',
        'subject' => '',
        'keywords' => '',
        'category' => '',
        'manager' => '',
        'company' => '',
      ),
    ),
    'imports' => 
    array (
      'read_only' => true,
      'ignore_empty' => false,
      'heading_row' => 
      array (
        'formatter' => 'slug',
      ),
      'csv' => 
      array (
        'delimiter' => ',',
        'enclosure' => '"',
        'escape_character' => '\\',
        'contiguous' => false,
        'input_encoding' => 'UTF-8',
      ),
      'properties' => 
      array (
        'creator' => '',
        'lastModifiedBy' => '',
        'title' => '',
        'description' => '',
        'subject' => '',
        'keywords' => '',
        'category' => '',
        'manager' => '',
        'company' => '',
      ),
    ),
    'extension_detector' => 
    array (
      'xlsx' => 'Xlsx',
      'xlsm' => 'Xlsx',
      'xltx' => 'Xlsx',
      'xltm' => 'Xlsx',
      'xls' => 'Xls',
      'xlt' => 'Xls',
      'ods' => 'Ods',
      'ots' => 'Ods',
      'slk' => 'Slk',
      'xml' => 'Xml',
      'gnumeric' => 'Gnumeric',
      'htm' => 'Html',
      'html' => 'Html',
      'csv' => 'Csv',
      'tsv' => 'Csv',
      'pdf' => 'Dompdf',
    ),
    'value_binder' => 
    array (
      'default' => 'Maatwebsite\\Excel\\DefaultValueBinder',
    ),
    'cache' => 
    array (
      'driver' => 'memory',
      'batch' => 
      array (
        'memory_limit' => 60000,
      ),
      'illuminate' => 
      array (
        'store' => NULL,
      ),
    ),
    'transactions' => 
    array (
      'handler' => 'db',
      'db' => 
      array (
        'connection' => NULL,
      ),
    ),
    'temporary_files' => 
    array (
<<<<<<< HEAD
      'local_path' => 'C:\\laragon\\www\\setbc-backend\\storage\\framework/cache/laravel-excel',
=======
      'local_path' => '/home/setbc.ci/public_html/storage/framework/cache/laravel-excel',
>>>>>>> 2fa7fcf (initial commit)
      'remote_disk' => NULL,
      'remote_prefix' => NULL,
      'force_resync_remote' => NULL,
    ),
  ),
  'filesystems' => 
  array (
    'default' => 'local',
    'disks' => 
    array (
      'local' => 
      array (
        'driver' => 'local',
<<<<<<< HEAD
        'root' => 'C:\\laragon\\www\\setbc-backend\\storage\\app',
=======
        'root' => '/home/setbc.ci/public_html/storage/app',
>>>>>>> 2fa7fcf (initial commit)
      ),
      'public' => 
      array (
        'driver' => 'local',
<<<<<<< HEAD
        'root' => 'C:\\laragon\\www\\setbc-backend\\storage\\app/public',
        'url' => 'http://localhost/storage',
=======
        'root' => '/home/setbc.ci/public_html/storage/app/public',
        'url' => 'http://setbc.ci/storage',
>>>>>>> 2fa7fcf (initial commit)
        'visibility' => 'public',
      ),
      's3' => 
      array (
        'driver' => 's3',
        'key' => '',
        'secret' => '',
        'region' => 'us-east-1',
        'bucket' => '',
        'url' => NULL,
        'endpoint' => NULL,
        'use_path_style_endpoint' => false,
      ),
    ),
    'links' => 
    array (
<<<<<<< HEAD
      'C:\\laragon\\www\\setbc-backend\\public\\storage' => 'C:\\laragon\\www\\setbc-backend\\storage\\app/public',
=======
      '/home/setbc.ci/public_html/public/storage' => '/home/setbc.ci/public_html/storage/app/public',
>>>>>>> 2fa7fcf (initial commit)
    ),
  ),
  'geoip' => 
  array (
    'log_failures' => true,
    'include_currency' => true,
    'service' => 'ipapi',
    'services' => 
    array (
      'maxmind_database' => 
      array (
        'class' => 'Torann\\GeoIP\\Services\\MaxMindDatabase',
<<<<<<< HEAD
        'database_path' => 'C:\\laragon\\www\\setbc-backend\\storage\\app/geoip.mmdb',
=======
        'database_path' => '/home/setbc.ci/public_html/storage/app/geoip.mmdb',
>>>>>>> 2fa7fcf (initial commit)
        'update_url' => 'https://download.maxmind.com/app/geoip_download?edition_id=GeoLite2-City&license_key=&suffix=tar.gz',
        'locales' => 
        array (
          0 => 'en',
        ),
      ),
      'maxmind_api' => 
      array (
        'class' => 'Torann\\GeoIP\\Services\\MaxMindWebService',
        'user_id' => NULL,
        'license_key' => NULL,
        'locales' => 
        array (
          0 => 'en',
        ),
      ),
      'ipapi' => 
      array (
        'class' => 'Torann\\GeoIP\\Services\\IPApi',
        'secure' => true,
        'key' => NULL,
<<<<<<< HEAD
        'continent_path' => 'C:\\laragon\\www\\setbc-backend\\storage\\app/continents.json',
=======
        'continent_path' => '/home/setbc.ci/public_html/storage/app/continents.json',
>>>>>>> 2fa7fcf (initial commit)
        'lang' => 'en',
      ),
      'ipgeolocation' => 
      array (
        'class' => 'Torann\\GeoIP\\Services\\IPGeoLocation',
        'secure' => true,
        'key' => NULL,
<<<<<<< HEAD
        'continent_path' => 'C:\\laragon\\www\\setbc-backend\\storage\\app/continents.json',
=======
        'continent_path' => '/home/setbc.ci/public_html/storage/app/continents.json',
>>>>>>> 2fa7fcf (initial commit)
        'lang' => 'en',
      ),
      'ipdata' => 
      array (
        'class' => 'Torann\\GeoIP\\Services\\IPData',
        'key' => NULL,
        'secure' => true,
      ),
      'ipfinder' => 
      array (
        'class' => 'Torann\\GeoIP\\Services\\IPFinder',
        'key' => NULL,
        'secure' => true,
        'locales' => 
        array (
          0 => 'en',
        ),
      ),
    ),
    'cache' => 'all',
    'cache_tags' => NULL,
    'cache_expires' => 30,
    'default_location' => 
    array (
      'ip' => '127.0.0.0',
      'iso_code' => 'US',
      'country' => 'United States',
      'city' => 'New Haven',
      'state' => 'CT',
      'state_name' => 'Connecticut',
      'postal_code' => '06510',
      'lat' => 41.31,
      'lon' => -72.92,
      'timezone' => 'America/New_York',
      'continent' => 'NA',
      'default' => true,
      'currency' => 'USD',
    ),
  ),
  'hashing' => 
  array (
    'driver' => 'bcrypt',
    'bcrypt' => 
    array (
      'rounds' => 10,
    ),
    'argon' => 
    array (
      'memory' => 1024,
      'threads' => 2,
      'time' => 2,
    ),
  ),
  'horizon' => 
  array (
    'domain' => NULL,
    'path' => 'horizon',
    'use' => 'default',
<<<<<<< HEAD
    'prefix' => 'bo_setbc_horizon:',
=======
    'prefix' => 'setbc_horizon:',
>>>>>>> 2fa7fcf (initial commit)
    'middleware' => 
    array (
      0 => 'web',
    ),
    'waits' => 
    array (
      'redis:default' => 60,
    ),
    'trim' => 
    array (
      'recent' => 60,
      'pending' => 60,
      'completed' => 60,
      'recent_failed' => 10080,
      'failed' => 10080,
      'monitored' => 10080,
    ),
    'metrics' => 
    array (
      'trim_snapshots' => 
      array (
        'job' => 24,
        'queue' => 24,
      ),
    ),
    'fast_termination' => false,
    'memory_limit' => 64,
    'defaults' => 
    array (
      'supervisor-1' => 
      array (
        'connection' => 'redis',
        'queue' => 
        array (
          0 => 'default',
          1 => 'jobs',
          2 => 'mail',
        ),
        'balance' => 'auto',
        'maxProcesses' => 3,
        'maxTime' => 0,
        'maxJobs' => 0,
        'memory' => 128,
        'tries' => 3,
        'timeout' => 60,
        'nice' => 0,
      ),
    ),
    'environments' => 
    array (
      'production' => 
      array (
        'supervisor-1' => 
        array (
          'maxProcesses' => 10,
          'balanceMaxShift' => 1,
          'balanceCooldown' => 3,
        ),
      ),
      'local' => 
      array (
        'supervisor-1' => 
        array (
          'maxProcesses' => 3,
        ),
      ),
    ),
  ),
  'leaflet' => 
  array (
    'zoom_level' => 13,
    'detail_zoom_level' => 16,
    'map_center_latitude' => '-4.0645722',
    'map_center_longitude' => '5.343924',
  ),
  'livewire-tables' => 
  array (
    'theme' => 'tailwind',
  ),
  'livewire-ui-modal' => 
  array (
    'include_css' => false,
    'include_js' => true,
    'component_defaults' => 
    array (
      'modal_max_width' => '2xl',
      'close_modal_on_click_away' => true,
      'close_modal_on_escape' => true,
      'close_modal_on_escape_is_forceful' => true,
      'dispatch_close_event' => false,
      'destroy_on_close' => false,
    ),
  ),
  'logging' => 
  array (
    'default' => 'stack',
    'deprecations' => NULL,
    'channels' => 
    array (
      'stack' => 
      array (
        'driver' => 'stack',
        'channels' => 
        array (
          0 => 'single',
        ),
        'ignore_exceptions' => false,
      ),
      'single' => 
      array (
        'driver' => 'single',
<<<<<<< HEAD
        'path' => 'C:\\laragon\\www\\setbc-backend\\storage\\logs/laravel.log',
=======
        'path' => '/home/setbc.ci/public_html/storage/logs/laravel.log',
>>>>>>> 2fa7fcf (initial commit)
        'level' => 'debug',
      ),
      'daily' => 
      array (
        'driver' => 'daily',
<<<<<<< HEAD
        'path' => 'C:\\laragon\\www\\setbc-backend\\storage\\logs/laravel.log',
=======
        'path' => '/home/setbc.ci/public_html/storage/logs/laravel.log',
>>>>>>> 2fa7fcf (initial commit)
        'level' => 'debug',
        'days' => 14,
      ),
      'slack' => 
      array (
        'driver' => 'slack',
        'url' => NULL,
        'username' => 'Laravel Log',
        'emoji' => ':boom:',
        'level' => 'debug',
      ),
      'papertrail' => 
      array (
        'driver' => 'monolog',
        'level' => 'debug',
        'handler' => 'Monolog\\Handler\\SyslogUdpHandler',
        'handler_with' => 
        array (
          'host' => NULL,
          'port' => NULL,
        ),
      ),
      'stderr' => 
      array (
        'driver' => 'monolog',
        'level' => 'debug',
        'handler' => 'Monolog\\Handler\\StreamHandler',
        'formatter' => NULL,
        'with' => 
        array (
          'stream' => 'php://stderr',
        ),
      ),
      'syslog' => 
      array (
        'driver' => 'syslog',
        'level' => 'debug',
      ),
      'errorlog' => 
      array (
        'driver' => 'errorlog',
        'level' => 'debug',
      ),
      'null' => 
      array (
        'driver' => 'monolog',
        'handler' => 'Monolog\\Handler\\NullHandler',
      ),
      'emergency' => 
      array (
<<<<<<< HEAD
        'path' => 'C:\\laragon\\www\\setbc-backend\\storage\\logs/laravel.log',
=======
        'path' => '/home/setbc.ci/public_html/storage/logs/laravel.log',
>>>>>>> 2fa7fcf (initial commit)
      ),
    ),
  ),
  'mail' => 
  array (
    'default' => 'smtp',
    'mailers' => 
    array (
      'smtp' => 
      array (
        'transport' => 'smtp',
<<<<<<< HEAD
        'host' => 'smtp.googlemail.com',
        'port' => '465',
        'encryption' => 'ssl',
        'username' => 'info.ahio225@gmail.com',
        'password' => 'bycwvegjcxetwnmx',
=======
        'host' => 'email-smtp.us-east-1.amazonaws.com',
        'port' => '465',
        'encryption' => 'ssl',
        'username' => 'AKIAUFBAR4KX6FPW7EPL',
        'password' => 'BPF8iUiLMhvUmbe3/nt3F3eEGlTSqm62TsQDjrV3uWRd',
>>>>>>> 2fa7fcf (initial commit)
        'timeout' => NULL,
        'auth_mode' => NULL,
      ),
      'ses' => 
      array (
        'transport' => 'ses',
      ),
      'mailgun' => 
      array (
        'transport' => 'mailgun',
      ),
      'postmark' => 
      array (
        'transport' => 'postmark',
      ),
      'sendmail' => 
      array (
        'transport' => 'sendmail',
        'path' => '/usr/sbin/sendmail -bs',
      ),
      'log' => 
      array (
        'transport' => 'log',
        'channel' => NULL,
      ),
      'array' => 
      array (
        'transport' => 'array',
      ),
      'failover' => 
      array (
        'transport' => 'failover',
        'mailers' => 
        array (
          0 => 'smtp',
          1 => 'log',
        ),
      ),
    ),
    'from' => 
    array (
<<<<<<< HEAD
      'address' => 'info.ahio225@gmail.com',
      'name' => 'BO SETBC',
=======
      'address' => 'noreply@setbc.ci',
      'name' => 'SETBC',
>>>>>>> 2fa7fcf (initial commit)
    ),
    'markdown' => 
    array (
      'theme' => 'default',
      'paths' => 
      array (
<<<<<<< HEAD
        0 => 'C:\\laragon\\www\\setbc-backend\\resources\\views/vendor/mail',
=======
        0 => '/home/setbc.ci/public_html/resources/views/vendor/mail',
>>>>>>> 2fa7fcf (initial commit)
      ),
    ),
  ),
  'masterkeys' => 
  array (
    'username' => '',
    'password' => '',
  ),
  'passport' => 
  array (
    'private_key' => NULL,
    'public_key' => NULL,
    'client_uuids' => true,
    'personal_access_client' => 
    array (
      'id' => NULL,
      'secret' => NULL,
    ),
    'storage' => 
    array (
      'database' => 
      array (
        'connection' => 'mysql',
      ),
    ),
  ),
  'project' => 
  array (
    'date_format' => 'Y-m-d',
    'time_format' => 'H:i:s',
    'datetime_format' => 'Y-m-d H:i:s',
    'flatpickr_date_format' => 'Y-m-d',
    'flatpickr_time_format' => 'H:i:S',
    'flatpickr_datetime_format' => 'Y-m-d H:i:S',
    'supported_languages' => 
    array (
      0 => 
      array (
        'title' => 'English',
        'short_code' => 'en',
      ),
    ),
    'pagination' => 
    array (
      'options' => 
      array (
        0 => 10,
        1 => 25,
        2 => 50,
        3 => 100,
      ),
    ),
  ),
  'queue' => 
  array (
<<<<<<< HEAD
    'default' => 'sync',
=======
    'default' => 'redis',
>>>>>>> 2fa7fcf (initial commit)
    'connections' => 
    array (
      'sync' => 
      array (
        'driver' => 'sync',
      ),
      'database' => 
      array (
        'driver' => 'database',
        'table' => 'jobs',
        'queue' => 'default',
        'retry_after' => 90,
        'after_commit' => false,
      ),
      'beanstalkd' => 
      array (
        'driver' => 'beanstalkd',
        'host' => 'localhost',
        'queue' => 'default',
        'retry_after' => 90,
        'block_for' => 0,
        'after_commit' => false,
      ),
      'sqs' => 
      array (
        'driver' => 'sqs',
        'key' => '',
        'secret' => '',
        'prefix' => 'https://sqs.us-east-1.amazonaws.com/your-account-id',
        'queue' => 'default',
        'suffix' => NULL,
        'region' => 'us-east-1',
        'after_commit' => false,
      ),
      'redis' => 
      array (
        'driver' => 'redis',
        'connection' => 'default',
        'queue' => 'default',
        'retry_after' => 90,
        'block_for' => NULL,
        'after_commit' => false,
      ),
    ),
    'failed' => 
    array (
      'driver' => 'database-uuids',
      'database' => 'mysql',
      'table' => 'failed_jobs',
    ),
  ),
  'sanctum' => 
  array (
    'stateful' => 
    array (
      0 => 'localhost',
      1 => 'localhost:3000',
      2 => '127.0.0.1',
      3 => '127.0.0.1:8000',
      4 => '::1',
<<<<<<< HEAD
      5 => 'localhost',
=======
      5 => 'setbc.ci',
>>>>>>> 2fa7fcf (initial commit)
    ),
    'guard' => 
    array (
      0 => 'web',
    ),
    'expiration' => NULL,
    'middleware' => 
    array (
      'verify_csrf_token' => 'App\\Http\\Middleware\\VerifyCsrfToken',
      'encrypt_cookies' => 'App\\Http\\Middleware\\EncryptCookies',
    ),
  ),
  'services' => 
  array (
    'mailgun' => 
    array (
      'domain' => NULL,
      'secret' => NULL,
      'endpoint' => 'api.mailgun.net',
    ),
    'postmark' => 
    array (
      'token' => NULL,
    ),
    'ses' => 
    array (
      'key' => '',
      'secret' => '',
      'region' => 'us-east-1',
    ),
  ),
  'session' => 
  array (
    'driver' => 'file',
    'lifetime' => 10,
    'expire_on_close' => false,
    'encrypt' => false,
<<<<<<< HEAD
    'files' => 'C:\\laragon\\www\\setbc-backend\\storage\\framework/sessions',
=======
    'files' => '/home/setbc.ci/public_html/storage/framework/sessions',
>>>>>>> 2fa7fcf (initial commit)
    'connection' => NULL,
    'table' => 'sessions',
    'store' => NULL,
    'lottery' => 
    array (
      0 => 2,
      1 => 100,
    ),
<<<<<<< HEAD
    'cookie' => 'bo_setbc_session',
=======
    'cookie' => 'setbc_session',
>>>>>>> 2fa7fcf (initial commit)
    'path' => '/',
    'domain' => NULL,
    'secure' => true,
    'http_only' => true,
    'same_site' => 'lax',
  ),
  'telescope' => 
  array (
    'domain' => NULL,
    'path' => 'telescope',
    'driver' => 'database',
    'storage' => 
    array (
      'database' => 
      array (
        'connection' => 'mysql',
        'chunk' => 1000,
      ),
    ),
    'enabled' => true,
    'middleware' => 
    array (
      0 => 'web',
      1 => 'Laravel\\Telescope\\Http\\Middleware\\Authorize',
    ),
    'only_paths' => 
    array (
    ),
    'ignore_paths' => 
    array (
      0 => 'nova-api*',
    ),
    'ignore_commands' => 
    array (
    ),
    'watchers' => 
    array (
      'Laravel\\Telescope\\Watchers\\BatchWatcher' => true,
      'Laravel\\Telescope\\Watchers\\CacheWatcher' => 
      array (
        'enabled' => true,
        'hidden' => 
        array (
        ),
      ),
      'Laravel\\Telescope\\Watchers\\ClientRequestWatcher' => true,
      'Laravel\\Telescope\\Watchers\\CommandWatcher' => 
      array (
        'enabled' => true,
        'ignore' => 
        array (
        ),
      ),
      'Laravel\\Telescope\\Watchers\\DumpWatcher' => 
      array (
        'enabled' => true,
        'always' => false,
      ),
      'Laravel\\Telescope\\Watchers\\EventWatcher' => 
      array (
        'enabled' => true,
        'ignore' => 
        array (
        ),
      ),
      'Laravel\\Telescope\\Watchers\\ExceptionWatcher' => true,
      'Laravel\\Telescope\\Watchers\\GateWatcher' => 
      array (
        'enabled' => true,
        'ignore_abilities' => 
        array (
        ),
        'ignore_packages' => true,
      ),
      'Laravel\\Telescope\\Watchers\\JobWatcher' => true,
      'Laravel\\Telescope\\Watchers\\LogWatcher' => true,
      'Laravel\\Telescope\\Watchers\\MailWatcher' => true,
      'Laravel\\Telescope\\Watchers\\ModelWatcher' => 
      array (
        'enabled' => true,
        'events' => 
        array (
          0 => 'eloquent.*',
        ),
        'hydrations' => true,
      ),
      'Laravel\\Telescope\\Watchers\\NotificationWatcher' => true,
      'Laravel\\Telescope\\Watchers\\QueryWatcher' => 
      array (
        'enabled' => true,
        'ignore_packages' => true,
        'slow' => 100,
      ),
      'Laravel\\Telescope\\Watchers\\RedisWatcher' => true,
      'Laravel\\Telescope\\Watchers\\RequestWatcher' => 
      array (
        'enabled' => true,
        'size_limit' => 64,
        'ignore_http_methods' => 
        array (
        ),
        'ignore_status_codes' => 
        array (
        ),
      ),
      'Laravel\\Telescope\\Watchers\\ScheduleWatcher' => true,
      'Laravel\\Telescope\\Watchers\\ViewWatcher' => true,
    ),
  ),
  'view' => 
  array (
    'paths' => 
    array (
<<<<<<< HEAD
      0 => 'C:\\laragon\\www\\setbc-backend\\resources\\views',
    ),
    'compiled' => 'C:\\laragon\\www\\setbc-backend\\storage\\framework\\views',
=======
      0 => '/home/setbc.ci/public_html/resources/views',
    ),
    'compiled' => '/home/setbc.ci/public_html/storage/framework/views',
>>>>>>> 2fa7fcf (initial commit)
  ),
  'flare' => 
  array (
    'key' => NULL,
    'reporting' => 
    array (
      'anonymize_ips' => true,
      'collect_git_information' => false,
      'report_queries' => true,
      'maximum_number_of_collected_queries' => 200,
      'report_query_bindings' => true,
      'report_view_data' => true,
      'grouping_type' => NULL,
      'report_logs' => true,
      'maximum_number_of_collected_logs' => 200,
      'censor_request_body_fields' => 
      array (
        0 => 'password',
      ),
    ),
    'send_logs_as_events' => true,
    'censor_request_body_fields' => 
    array (
      0 => 'password',
    ),
  ),
  'ignition' => 
  array (
    'editor' => 'phpstorm',
    'theme' => 'light',
    'enable_share_button' => true,
    'register_commands' => false,
    'ignored_solution_providers' => 
    array (
      0 => 'Facade\\Ignition\\SolutionProviders\\MissingPackageSolutionProvider',
    ),
    'enable_runnable_solutions' => NULL,
    'remote_sites_path' => '',
    'local_sites_path' => '',
    'housekeeping_endpoint_prefix' => '_ignition',
  ),
  'livewire-alert' => 
  array (
    'alert' => 
    array (
      'position' => 'top-end',
      'timer' => 3000,
      'toast' => true,
      'text' => NULL,
      'showCancelButton' => false,
      'showConfirmButton' => false,
    ),
    'confirm' => 
    array (
      'icon' => 'warning',
      'position' => 'center',
      'toast' => false,
      'timer' => NULL,
      'showConfirmButton' => true,
      'showCancelButton' => true,
      'cancelButtonText' => 'No',
      'confirmButtonColor' => '#3085d6',
      'cancelButtonColor' => '#d33',
    ),
  ),
  'livewire' => 
  array (
    'class_namespace' => 'App\\Http\\Livewire',
<<<<<<< HEAD
    'view_path' => 'C:\\laragon\\www\\setbc-backend\\resources\\views/livewire',
=======
    'view_path' => '/home/setbc.ci/public_html/resources/views/livewire',
>>>>>>> 2fa7fcf (initial commit)
    'layout' => 'layouts.app',
    'asset_url' => NULL,
    'app_url' => NULL,
    'middleware_group' => 'web',
    'temporary_file_upload' => 
    array (
      'disk' => NULL,
      'rules' => NULL,
      'directory' => NULL,
      'middleware' => NULL,
      'preview_mimes' => 
      array (
        0 => 'png',
        1 => 'gif',
        2 => 'bmp',
        3 => 'svg',
        4 => 'wav',
        5 => 'mp4',
        6 => 'mov',
        7 => 'avi',
        8 => 'wmv',
        9 => 'mp3',
        10 => 'm4a',
        11 => 'jpg',
        12 => 'jpeg',
        13 => 'mpga',
        14 => 'webp',
        15 => 'wma',
      ),
      'max_upload_time' => 5,
    ),
    'manifest_path' => NULL,
    'back_button_cache' => false,
    'render_on_redirect' => false,
  ),
  'tinker' => 
  array (
    'commands' => 
    array (
    ),
    'alias' => 
    array (
    ),
    'dont_alias' => 
    array (
      0 => 'App\\Nova',
    ),
  ),
);
