MediaWiki on Toolforge demo
===========================

This repo contains helper scripts and other information to assist in running
a MediaWiki wiki on the Toolforge hosting service.

Usage
-----

```
$ become <tool>
$ git init
$ git checkout -b main
$ git remote add origin <repository-url>
$ git pull origin main
$ git branch --set-upstream-to=origin/main main
$ webservice shell
$ bin/install.sh
```

License
-------
[GPL-2.0-or-later](https://www.gnu.org/licenses/old-licenses/gpl-2.0.html)
