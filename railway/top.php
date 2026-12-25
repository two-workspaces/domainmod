<?php
// DomainMOD's own hook for site-wide settings. Railway serves the site over HTTPS only, so
// the session cookie is marked Secure (single sign-on needs this too).
$force_https = 1;
