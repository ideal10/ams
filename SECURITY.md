# Security

AMS handles tenant financial administration data and public-facing citizen
flows. Treat security issues as private internal incidents.

## Reporting

Do not disclose vulnerabilities in public issue descriptions, pull request
comments, screenshots, or logs.

Report suspected vulnerabilities through the internal security or engineering
lead channel used by the AMS team. Include:

- affected environment and tenant context, if known;
- affected route, screen, command, job, or integration;
- reproduction steps;
- observed impact;
- relevant logs or screenshots with sensitive data redacted.

## Sensitive Data

- Do not commit `.env` files, credentials, tokens, tenant database dumps, or
  production logs.
- Redact document numbers, owner data, payment identifiers, and tenant-specific
  financial values unless they are synthetic test data.
- Public controllers and pages must expose only data intentionally approved for
  citizen-facing workflows.

## Fix Handling

Security fixes should use focused pull requests with minimal blast radius.
Include verification for both the vulnerable path and the expected valid path.
