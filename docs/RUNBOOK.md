# Runbook

Where to find how to run, test, release and repair the addon. The explanations are in `docs/runbook/`.

| I want to … | Go to |
|---|---|
| Run a working copy in a Statamic site, and see frontend changes | [runbook/local.md](runbook/local.md) |
| Run the tests, also against older versions | [testing.md](testing.md) |
| Release a version, or undo one | [runbook/release.md](runbook/release.md) |
| Find out why something does not work on a site | [runbook/troubleshooting.md](runbook/troubleshooting.md) |

The addon has no server and no environment variables of its own. A site configures it in `config/statamic/asset-usage.php`, which describes every option.
