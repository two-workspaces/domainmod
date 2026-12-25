# Deploy and Host DomainMOD on Railway

[![Deploy on Railway](https://railway.com/button.svg)](https://railway.com/deploy/domainmod?referralCode=sLjDXb&utm_medium=integration&utm_source=button&utm_campaign=domainmod)

[DomainMOD](https://github.com/domainmod/domainmod) is an open-source manager for your domains, hosting and SSL certificates. It keeps every registrar, account, renewal date and cost in one place, reminds you before something expires, and reports what it all costs in the currency you choose. This template runs the official image, pinned to release 5.01.0, with its own MariaDB.

## About Hosting DomainMOD

- **Nobody else can claim it.** DomainMOD normally makes the first visitor its administrator through a web installer. Here that installer is finished with your own generated password before the site opens, and its address is closed afterwards.
- **Saved credentials are encrypted.** Registrar API keys, passwords and two-factor secrets are encrypted with a key generated for your deploy, so a copy of the database doesn't give them away.
- **Scheduled tasks run by themselves.** Reminders, exchange rates and domain refreshes run every 10 minutes inside the service, with nothing to set up.
- **Two services, two volumes.** MariaDB holds the data and is reachable only inside the project. The DomainMOD volume keeps sign-ins and the progress of a restore across redeploys.
- **A clear page instead of a crash loop.** If a variable is wrong, or MariaDB doesn't answer, the domain says what to fix.

## Common Use Cases

- An agency tracking the domains, hosting and certificates of its clients, with the cost for each
- An IT team that wants renewal reminders to reach a shared channel instead of one person's inbox
- Domain investors following what each name cost, what it earned and which ones to drop
- Replacing the spreadsheet of domains spread over several registrars

## Dependencies for DomainMOD Hosting

- MariaDB (included)

### Deployment Dependencies

- [DomainMOD on GitHub](https://github.com/domainmod/domainmod)
- [DomainMOD user guide](https://domainmod.org/docs/userguide/)
- [Template source on GitHub](https://github.com/two-workspaces/domainmod)

### Implementation Details

**Sign in.** When the deploy is done, open the DomainMOD service's domain and sign in as `admin` with `ADMIN_PASSWORD` from the service's **Variables** tab. You can choose another name with `ADMIN_USERNAME` before the first deploy, which is worth doing: ten wrong passwords lock a name for 15 minutes, whoever types them. A password you change in DomainMOD stays changed. Giving `ADMIN_PASSWORD` a new value resets it, which also helps if you are locked out. There is no public sign-up: add people under **Administration → Users**.

**Reminders.** Slack, Microsoft Teams, Discord, Telegram and webhooks are set up under **Administration → Notifications**. Email needs an SMTP server under **Administration → System Settings**, and [Railway allows outbound SMTP on the Pro plan and up](https://docs.railway.com/networking/outbound-networking).

**Adding domains.** Paste a list into the **Bulk Updater**, import a CSV file, or connect a registrar's API through the **Domain Queue**. The **Refresh** button on a domain reads its expiry date and name servers from public RDAP and WHOIS data.

**The encryption key.** Keep a copy of `DOMAINMOD_SECRET_KEY`. It isn't in DomainMOD's backups, and without it the saved credentials have to be entered again.

**Backups.** **Administration → Backup & Restore** downloads the whole database as one file. This template takes restore files of up to 50 MB, where the stock image stops at 2 MB. [Volume backups](https://docs.railway.com/volumes/backups) on MariaDB work too.

**Custom domain.** Add it to the DomainMOD service, then set it as the full URL under **Administration → System Settings**, which is where links in reminders come from.

**Updates.** When a new version of this template is deployed, the database is upgraded on start. Take a backup first.

**Memory.** Measured on Railway with 1,000 domains and ten people browsing at once: DomainMOD stayed under 0.2 GB and MariaDB under 0.13 GB, also with a limit of 0.5 GB for each.

## Why Deploy DomainMOD on Railway?

Railway gives DomainMOD an HTTPS address, keeps MariaDB on a private network, and redeploys without losing your data. There is no price per domain or per user: you pay for the memory and storage the two services use.

This is an independent community template, not affiliated with DomainMOD. The wrapper is MIT licensed; DomainMOD is licensed under the GPL 3.0, and its source is in the links above.
