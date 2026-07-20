# AI Agent Integration

AMS uses Laravel Boost to give AI coding agents Laravel-aware tooling,
version-specific ecosystem guidance, and project-specific AMS context.

## Installed Tooling

Laravel Boost is installed as a development dependency:

- `laravel/boost`;
- `laravel/mcp`;
- `laravel/roster`.

Boost exposes the local MCP server through:

```bash
php artisan boost:mcp
```

Supported project agents:

- Codex;
- Claude Code.

Generated MCP configuration file:

- `.codex/config.toml`: Codex MCP server configuration;

Claude Code can use the generated `CLAUDE.md` guidance and its local MCP setup
when configured by the developer's Claude environment.

Generated guideline files:

- `AGENTS.md`: Codex and agent-compatible project guidance;
- `CLAUDE.md`: Claude Code project guidance.

Generated skill directories:

- `.agents/skills`: Codex-compatible Boost skills;
- `.claude/skills`: Claude Code Boost skills.

## AMS Context

Project-specific Boost context lives in:

- `.ai/guidelines/ams-internal-docs.md`.

Boost includes this file when regenerating `AGENTS.md` and `CLAUDE.md`. Keep
AMS-specific agent rules there instead of manually editing generated Boost
sections.

The custom guideline tells agents to use the internal documentation before code
changes, especially:

- `docs/README.md`;
- `docs/project-orientation.md`;
- `docs/architecture.md`;
- `docs/naming-and-language.md` (see `docs/refactor-changelog.md` for historical
  v0.1→v0.2 decisions; migration classification guidance lives in
  `docs/developer-checklists.md`);
- `docs/backend-guide.md`;
- `docs/frontend-guide.md`;
- `docs/treasury-property-tax.md`;
- `docs/data-tenancy-legacy.md`;
- `docs/testing-and-verification.md`;
- `docs/local-development.md`;
- `docs/developer-checklists.md`.

This mirrors `.ai/guidelines/ams-internal-docs.md`, which is the actual source
Boost reads — keep the two in sync when either changes.

## Expected Agent Workflow

Agents working in this repository should:

1. Use Laravel Boost's `search-docs` tool before changing Laravel, Inertia,
   Vue, PHPUnit, Pint, Wayfinder, Pennant, or Pulse behavior.
2. Use Boost MCP tools such as `database-schema`, `database-query`,
   `browser-logs`, and `get-absolute-url` when available.
3. Read the relevant internal docs before changing AMS architecture, naming,
   tenancy, schema, legacy migration, or PropertyTax behavior.
4. Keep generated Boost guidance and skills in sync with the checked-in
   `.ai/guidelines` source.

When Boost tools are unavailable, agents should fall back to normal repository
inspection and still follow the internal docs.

## Refreshing Boost Files

After changing `.ai/guidelines/*`, installed packages, or agent support, refresh
Boost output and then remove any generated files for unsupported agents before
committing:

```bash
php artisan boost:install --guidelines --skills --mcp --no-interaction
```

If only AMS guidance changed, a narrower refresh is enough:

```bash
php artisan boost:install --guidelines --no-interaction
```

Review generated files before committing. Avoid editing generated Boost blocks
directly unless the change also has a durable source under `.ai/guidelines`.
Only Codex and Claude Code agent artifacts should be committed for this project.
