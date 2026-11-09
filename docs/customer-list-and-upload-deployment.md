Upload these files, preserving their paths:

- application/controllers/Individual_customers.php
- application/controllers/Corporate_customers.php
- application/views/corporate_customers/corporate_customers_form.php
- application/views/corporate_customers/corporate_edit.php
- system/libraries/Upload.php
- .htaccess
- .user.ini

The Individual Customers list now passes search, filters and pagination in the
correct order and preserves filters when changing pages. No database migration
is needed.

Corporate customer documents and shareholder identification uploads now allow
100 MB per file (102,400 KB), with a 1 GB combined request limit. The old
application limits varied: 2 MB for some shareholder uploads, 10 MB for edits
and additional documents, and 200,000 KB for some creation uploads. PHP or the
web server could impose a lower limit.

Upload both hidden configuration files to the application root. Apache mod_php
reads .htaccess; PHP-FPM/FastCGI reads .user.ini, which can take up to five minutes
to be reloaded. If the host disallows overrides, set these values in the hosting
panel or active PHP configuration:

```ini
upload_max_filesize = 100M
post_max_size = 1024M
max_input_time = 300
max_execution_time = 300
```

For Nginx, the administrator must also set `client_max_body_size 1024m;` in the
site/server configuration and reload Nginx. Check equivalent request-body limits
on any proxy or hosting service. If uploads take more than five minutes, increase
the server's upload/request timeouts. PHP settings cannot override proxy limits.

Verify in the web server's PHP runtime that upload_max_filesize is at least 100M
and post_max_size at least 1024M; the CLI may use a different PHP configuration.
Test an allowed PDF larger than 10 MB when adding and editing a corporate
customer, including additional documents and shareholder identification.
Confirm a file of exactly 100 MB succeeds and a larger file is rejected.
Large files remain subject to the existing allowed file types.

Check the Individual Customers list without filters, with a known customer
name or client ID, with each filter, and on the second page. The list, count and
exports should agree.
