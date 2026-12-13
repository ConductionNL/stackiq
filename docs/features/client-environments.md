<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
  -->

# Client environments

A client environment is one Nextcloud installation that you run for a client, or that a client runs itself and reports to you. Stackiq records which environment it is, where it runs, which Nextcloud version and apps run on it, and which client it belongs to. Every change to its apps or its Nextcloud version becomes an entry in its change log, so you can see what changed and when.

Specification: [`openspec/changes/client-environment-installation/specs/client-environment-installation/spec.md`](https://github.com/ConductionNL/stackiq/blob/main/openspec/changes/client-environment-installation/specs/client-environment-installation/spec.md).

## Who can see environments

Only the staff groups an administrator chooses can read and change environments and their changes. Until an administrator chooses groups, only administrators can. Clients never read environments in stackiq directly; they see their own environment in their portal.

An administrator sets the groups through the API:

```
PUT /index.php/apps/stackiq/api/settings/environment-staff-groups
{"groups": ["beheer"]}
```

A group that does not exist is refused and nothing changes. An empty list means administrators only again. `GET` on the same address shows the current groups.

## The Environments list

![The Environments list](../images/client-environments.png)

Open **Applications** in the navigation menu, then **Environments**. The list shows each environment's client, address, kind, Nextcloud version, status and last report. The filters above the list select the active environments, the self-hosted ones and the retired ones.

An environment has:

- **Address**, **Other addresses** and **Test address**.
- **Kind**: on the platform, on an instance you run, or self-hosted by the client. A self-hosted environment holds only what the client reports: its address, its Nextcloud version and its apps. Hosting party and location stay empty.
- **Client**: the pipelinq client it belongs to. An environment can be saved without a client only while it is planned.
- **Hosting party** and **Hosting location** (NL, EU, US or elsewhere). The hosting party is shown on mijn.conduction.nl only.
- **Nextcloud version** and **edition**, **Package**, **Support tier** and **Client since**.
- **Status**: planned (ordered, not live yet), active, suspended or retired. A retired environment keeps its change log.
- What the client uses: storage in use, users in total and users active in the last 30 days, the certificate's end date, the identity provider, how groups are synchronised and whether administrators need a second step to sign in. Contracted storage and licences are not stored here; they belong to the client's subscription.

## An environment's page

The page shows the environment's data, its use and sign-in, its apps with their installed versions, and **Recent changes**, newest first.

![An environment's apps](../images/client-environment-detail.png)

## How the change log fills itself

When an environment is saved with a different app list or Nextcloud version, stackiq compares the stored and the new state and writes one change per difference:

- an app installed, with its version;
- an app updated, from the old to the new version;
- an app removed;
- Nextcloud updated, from the old to the new version.

A report that names the same apps and versions writes nothing. The changes are written in the background, just after the save, and each carries the environment's client.

Each installed app is linked to the application in the catalogue with the same Nextcloud app id. Fill in **Nextcloud app id** on an application (for example `dossiq`) to make the link.
