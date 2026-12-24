# swmtwiki

MediaWiki of https://swmtwiki.toolforge.org, based on [mwdemo](https://gitlab.wikimedia.org/toolforge-repos/mwdemo).

| File | |
| --- | --- |
| `etc/LocalSettings.php` | settings of the wiki |
| `versions.txt` | commit of MediaWiki, every extension and the skin |
| `bin/build.sh` | puts them in `public/w` while the image is built |
| `bin/start.sh` | updates the database and starts the wiki or the job runner |
| `toolforge.yaml` | what runs on Toolforge |

Pages and users are in ToolsDB, in `<tool user>__mediawiki`. Uploads are off, nothing is kept in the home directory.

## Deploy

Pushing to `main` builds the wiki in CI and deploys it, with the CI variable `TOOLS_DEPLOY_TOKEN` (`toolforge components deploy-token create`).

These envvars are needed: `MW_SECRET_KEY`, `MW_UPGRADE_KEY`, `OAUTH_CLIENT_ID`, `OAUTH_CLIENT_SECRET`.

## Update MediaWiki

    bash bin/bump.sh
    git commit -am "update mediawiki"
    git push

## Add an extension

Add a line to `versions.txt` and `wfLoadExtension` to `etc/LocalSettings.php`. Extensions with git submodules, like VisualEditor, need them in `bin/build.sh` too.

## Maintenance scripts

    kubectl exec -it deploy/jobrunner -- launcher bash bin/mwmaint showSiteStats

Logs: `toolforge jobs logs jobrunner`, `toolforge webservice logs`.

## License

GPL-2.0-or-later
