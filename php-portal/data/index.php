<?php
// Deny direct HTTP access to SQLite database directory on Apache
http_response_code(403);
exit('Forbidden');
