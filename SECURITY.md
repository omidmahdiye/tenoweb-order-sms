# Security policy

Security fixes are provided on the latest release. Upgrade before reporting a problem.

Use this repository's GitHub **Security → Report a vulnerability** option for private reports. Do not post OTPs, API credentials, customer records, or exploitable details in public issues. Include the affected version, a minimal reproduction, impact, and environment details.

The SMS provider is an external service. API credentials belong only in WordPress settings or the server configuration, never in source control. Configure HTTPS and reliable cron before deploying. Forwarded IP headers are deliberately not trusted; configure the web server's client IP handling when using a reverse proxy.
