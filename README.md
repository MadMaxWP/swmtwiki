# swmtwiki

MediaWiki of https://swmtwiki.toolforge.org, based on [mwdemo](https://gitlab.wikimedia.org/toolforge-repos/mwdemo).

| File | |
| --- | --- |
| `etc/LocalSettings.php` | settings of the wiki |
| `versions.txt` | commit of MediaWiki, every extension and the skin |
| `bin/build.sh` | puts them in `public/w` while the image is built |
| `bin/start.sh` | updates the database and starts the wiki or the job runner |
| `bin/check.sh` | starts the built wiki in CI, to see if it works |
| `bin/autopromote.php` | makes global sysops, stewards and global rollbackers editors, every 30 minutes |
| `extensions/WikimediaAccounts` | keeps the account of users who are renamed on Wikimedia |
| `toolforge.yaml` | what runs on Toolforge |

Pages and users are in ToolsDB, in `<tool user>__mediawiki`. Uploads are off, nothing is kept in the home directory.

## Access

Only editors, bots, admins and bureaucrats can read and edit. Everyone else sees the main page, and with an account also their own user page, talk page and preferences, where they can set a signature and an email address. Give access with the `editor` group in Special:UserRights.

## Renamed users

Users are matched by the ID of their Wikimedia account. When someone is renamed, the account here is renamed at the next login or by the job that runs every 30 minutes, with its rights, edits and user pages.

A second account made after a rename is merged into the first one and removed. When both have a user page or talk page, the histories are joined on the same page and the talk page keeps the text of both. Merges are in Special:Log/usermerge, they can't be undone.

## Deploy

Pushing to `main` builds the wiki in CI and deploys it, with the CI variable `TOOLS_DEPLOY_TOKEN` (`toolforge components deploy-token create`).

These envvars are needed: `MW_SECRET_KEY`, `MW_UPGRADE_KEY`, `OAUTH_CLIENT_ID`, `OAUTH_CLIENT_SECRET`.

## Update MediaWiki

The weekly pipeline schedule takes the newest commits, builds and checks the wiki, commits `versions.txt` and deploys it. When something fails, the wiki stays as it is. It needs **Allow Git push requests to the repository** in Settings > CI/CD > Job token permissions.

By hand:

    bash bin/bump.sh
    git commit -am "update mediawiki"
    git push

To go back, revert the commit.

## Add an extension

Add a line to `versions.txt` and `wfLoadExtension` to `etc/LocalSettings.php`. Extensions with git submodules, like VisualEditor, need them in `bin/build.sh` too.

## Maintenance scripts

    kubectl exec -it deploy/jobrunner -- launcher bash bin/mwmaint showSiteStats

Logs: `toolforge jobs logs jobrunner`, `toolforge webservice logs`.

## License

GPL-2.0-or-later
