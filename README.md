# WAMPP Windows

Portable local web stack for Windows. Apache is the default web server. Nginx is optional and uses the same sites, PHP versions, hosts file, Mailpit, and FTP. The install folder can live anywhere on disk.

Control panel: [http://localhost/panel/](http://localhost/panel/) (localhost only).

![PatilWeb CPanel overview](pic/panel-overview.png)

## Quick start

1. **Download** the [latest release](https://github.com/amolpatil2025/WAMPP_Windows/releases) or [ApachePHPWindows.exe](https://github.com/amolpatil2025/WAMPP_Windows/releases/download/1.5/ApachePHPWindows.exe).
2. **Extract** the ZIP (or run the installer) to a folder such as `C:\web`.
3. **Run** `start.bat`. It starts the tray, the selected web server, the default PHP, Mailpit, and FTP, then opens the panel.
4. **Allow** Windows Firewall if it asks the first time (Apache, Nginx, or PHP).
5. Put site files in `htdocs`, or add a custom domain from **Sites**.

Stop everything with `stop.bat`.

**Requirements**

- Windows 8 or later
- [Visual C++ Redistributable (x86)](https://aka.ms/vc14/vc_redist.x86.exe) for the Win32 Apache and PHP builds
- Optional: MySQL or MariaDB on `127.0.0.1:3306` for the database tools and phpMyAdmin

## What is included

| Component | Location | Notes |
|-----------|----------|--------|
| Apache 2.4 | `Apache24\` | Default web server. [Apache Lounge](https://www.apachelounge.com/download/) Win32 |
| Nginx | `nginx_server\` | Optional. `nginx.exe` starts with prefix `nginx_server` |
| PHP | `phpX.Y.Z\` | Any folder with `php-cgi.exe`. FastCGI port is assigned automatically |
| Mailpit | `mailpit\` | Local SMTP catcher. SMTP `:1025`, inbox [http://127.0.0.1:8025/](http://127.0.0.1:8025/) |
| FTP | `scripts\ftp-server.php` | Plain FTP, default `:2121`. Accounts in `ftp\ftp.json` |
| Sites | `htdocs\` | Document root, panel, phpMyAdmin |
| Panel data | `htdocs\panel\data\` | `settings.json`, sites, PHP runtime map |
| Tray | `tray\WebStackTray.ps1` | Start, stop, and restart from the notification area |
| Scripts | `scripts\` | Hidden start/stop helpers |

Only one program listens on port 80. Starting Apache stops Nginx, and starting Nginx stops Apache. PHP, Mailpit, and FTP stay up either way.

The choice is saved in `htdocs\panel\data\settings.json` as `"web_server": "apache"` or `"nginx"`. `"default_php"` is the version used by localhost.

## Control panel

Open [http://localhost/panel/](http://localhost/panel/) or [http://127.0.0.1/panel/](http://127.0.0.1/panel/).

| Page | What it does |
|------|----------------|
| Overview | Stack health, Apache / Nginx switch, service start and stop, PHP versions, PHP download, shortcuts |
| Sites | Custom domains with their own folder and PHP version. Writes Apache and Nginx configs and updates the Windows hosts file |
| PHP Config | Simple and Advanced `php.ini` editors. **Details** shows the live runtime (the same values as `phpinfo()`): version, loaded ini, limits, extensions, and every directive |
| Config editor | `httpd.conf`, Apache PHP vhosts, `nginx.conf`, and each `php.ini`, with a backup on save |
| Logs | Apache, Nginx, and PHP logs, filtered by type, domain, and message |
| Database | Connection settings, schema browser, and SQL. phpMyAdmin opens at [http://localhost/phpmyadmin/](http://localhost/phpmyadmin/) |
| FTP | Port, bind address, and upload accounts locked to a home folder |
| Files | Browse and edit files under this install. A separate file manager is linked from the sidebar |

Overview also links to the Mailpit inbox. The first run can show a firewall card that allows Apache, Nginx, and PHP through Windows Firewall.

### Sites and PHP hosts

Built-in names are written into the hosts file between the panel markers.

| Hosts | PHP |
|-------|-----|
| `localhost`, `latest`, `localhost.latest` | Default PHP from settings |
| `php80`, `localhost80`, `localhost.php80` | The matching `php*` folder (the number is major + minor, so 8.0 is `80`) |

Custom sites keep their own document root and PHP version. Saving a site regenerates the Apache vhost and `nginx_server\conf\generated\stack.conf`, then reloads whichever server owns port 80.

### Apache or Nginx

Use the **Apache / Nginx** switch on Overview, or the tray. The switch moves port 80. Sites and PHP listeners do not change.

Nginx config lives in `nginx_server\conf\`. The panel generates `conf\generated\stack.conf` from the same site list Apache uses. Do not hand-edit that generated file.

Nginx does not read `.htaccess`. Rewrite rules that work under Apache need an Nginx `location` if you switch servers.

While Apache holds port 80, Nginx's config test can report that the bind failed. A line that says the syntax is ok still means the file is valid.

## Tray

`start.bat` launches `tray\WebStackTray.ps1`. Right-click the icon:

- **Start / Stop / Restart Apache** and **Start / Stop / Restart Nginx**. These change only the web server. PHP keeps running.
- **Start Apache + PHP 8.0** and **Stop Apache + PHP 8.0**. The names follow the selected server and the default PHP version. This pair starts or stops both.
- **Start All** and **Stop All** cover the web server, PHP, Mailpit, and FTP.
- **Stop PHP (keep default)** stops extra PHP versions and leaves localhost's PHP up.
- Start and stop Mailpit, FTP, and each installed PHP version.
- Open the panel, localhost, or the mail inbox.

Menu labels refresh every few seconds from `settings.json` and the listening ports.

## Layout

```
Apache24\                 Apache httpd
nginx_server\             nginx.exe, conf\, logs\
php8.0.30\                one FastCGI build (add more phpX.Y.Z folders)
htdocs\                   sites, panel, phpMyAdmin
htdocs\panel\             control panel
mailpit\                  SMTP catcher
ftp\                      FTP accounts
scripts\                  start, stop, and server switch helpers
tray\                     notification-area menu
start.bat                 tray + stack + open panel
stop.bat                  stop web server, PHP, Mailpit, and FTP
```

## Screenshots

| Overview | Sites | PHP Config |
|:--------:|:-----:|:----------:|
| ![Overview](pic/panel-overview.png) | ![Sites](pic/panel-sites.png) | ![PHP Config](pic/panel-php-config.png) |

| PHP details | Logs | Config editor |
|:-----------:|:----:|:-------------:|
| ![PHP details](pic/panel-php-details.png) | ![Logs](pic/panel-logs.png) | ![Config editor](pic/panel-config.png) |

| Database | FTP | Files |
|:--------:|:---:|:-----:|
| ![Database](pic/panel-database.png) | ![FTP](pic/panel-ftp.png) | ![Files](pic/panel-files.png) |

| Mailpit | phpMyAdmin | System tray |
|:-------:|:----------:|:-----------:|
| ![Mailpit](pic/mailpit.png) | ![phpMyAdmin](pic/phpmyadmin.png) | ![Tray menu](pic/tray_menu.png) |

## Links

- GitHub: https://github.com/amolpatil2025/WAMPP_Windows
- Releases: https://github.com/amolpatil2025/WAMPP_Windows/releases
- SourceForge: https://sourceforge.net/projects/windows-apache-with-multi-php/
