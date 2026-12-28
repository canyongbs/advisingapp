# Local Setup

### Requirements

- [Docker](https://docs.docker.com/get-docker/) version `26.0.0` or higher
- [Docker Compose](https://docs.docker.com/compose/install/) version `2.25.0` or higher (It is most likely that the way
  you installed Docker already came with Docker Compose, so on most systems you probably need not install this)
- [NVM (Node Version Manager)](https://github.com/nvm-sh/nvm) (Optional, but recommended)

### Pre-Setup

#### NVM

NVM is used in this project to ensure that the correct version of Node is being used. This is not a requirement, but it
is highly recommended. If you do not wish to use NVM, you can simply install the correct version of Node on your host
machine and skip the NVM setup.

To install NVM, follow the instructions on
the [NVM GitHub page | Installing and Updating](https://github.com/nvm-sh/nvm#installing-and-updating)

After installing NVM, you can install the correct version of Node by running the following command in the root of the
project:

```bash
nvm install
```

This will install the version of Node specified in the `.nvmrc` file. You can then use this version of Node by running
the following command:

```bash
nvm use
```

Details on how to automatically use the correct version of Node when entering the project directory can be found on
the [NVM GitHub page | Deeper Shell Integration](https://github.com/nvm-sh/nvm#deeper-shell-integration)

#### Local hosts file

In order to access the application in a web browser either in local or remote development you will need to place the
following in your local `/etc/hosts` (or equivalent) file:

```bash
127.0.0.1 advisingapp.local
127.0.0.1 mail.tools.advisingapp.local
127.0.0.1 redis.tools.advisingapp.local
127.0.0.1 test.advisingapp.local
```

> Note: If you want any other tenant domains other than `test.advisingapp.local` you will need to add them to your
> `etc/hosts` file in the same way as well.

### Setup

Going forward this document will make reference to the `pls` command.

The `pls` command is a custom-made script that acts as a tool to run our sometimes complex `docker compose` and other
related commands. For installation and usage details, see the
[pls installation guide](https://github.com/canyongbs/common/blob/main/docs/how-tos/pls.md).
This documentation will assume you have installed `pls` and it is available in your shell.

#### 1. Initial setup

The following instructions use a combination of commands run on the host and commands run in helper containers to
facilitate the initial setup of the project.

Typically these commands only need to be run when first setting up the project. All further work can be done while
within a shell of the `app` container.

> Note: The commands run in helper containers, like `pls composersetup`, are done in containers to prevent the need to
> have OS dependencies installed on the host. They also run processes to ensure file permissions and further setup are
> correct.
>
> As mentioned above, typically you only need run these commands when first setting up the project. Further composer
> installs, npm installs, and other commands can typically be done from within a shell of the `app` container. But
> sometimes if something gets broken with dependencies the respective `composersetup` and `npmsetup` commands can be
> used
> to re-install while the `app` container is shutdown.

##### 1.1 Create a `.env`

Create an `.env` file based on `.env.example`

```bash
cp .env.example .env
```

##### 1.2 Install Composer Dependencies

```bash
pls composersetup
```

##### 1.3 JS Dependencies Installation and Build

```bash
pls npmsetup
```

##### 1.4 Generate an Encryption Key

```bash
pls ih php artisan key:generate
```

##### 1.5 Generate Web Push Keys

Generate the VAPID keys used for desktop browser notifications:

```bash
pls ih php artisan webpush:vapid
```

---

#### 2. Start the containers and open a shell into the main PHP container

Run the following command to start the containers:

```bash
pls up -d
```

Once the containers are started you can now start a shell into the main PHP container by running the following command:

```bash
pls shell
```

All following commands will and should be run from within the PHP container.

---

#### 4. Set up the application

We will set up the application by running the following commands:

```bash
php artisan migrate:landlord:fresh
```

The above commands will set up the application for the "landlord" database. The landlord database is in charge of
holding all information on tenants. Next we will set up a tenant.

> Note: This command above actually in most cases is not needed since the Landlord is migrated on initial startup of the
> web service in local development

```bash
php artisan tenants:create [A Name for the Tenant] [A domain for the tenant] -y
```

Example : `php artisan tenants:create test test.advisingapp.local -y`

These commands will create a new tenant with the name and domain you supplied and then refresh and seed the tenant's
database.

After this the application should be accessible at the domain you supplied.

The containers can be stopped by running `pls stop` and turned back on by running `pls up -d`

Setup is now complete.

---

### Laravel Boost (MCP for AI tooling)

This project ships with [Laravel Boost](https://github.com/laravel/boost) already configured. Boost runs as an
[MCP](https://modelcontextprotocol.io/) server that gives AI assistants (e.g. GitHub Copilot in VS Code) project-aware
tools such as database schema inspection, read-only database queries, documentation search, and more.

The MCP configuration lives in the committed `.vscode/mcp.json` file, so there is **nothing to generate** — it works out
of the box as long as `pls` is installed correctly. The configured command runs Boost _inside_ the `app` container:

```jsonc
{
    "servers": {
        "laravel-boost": {
            "command": "${userHome}/.pls/bin/pls",
            "args": ["exec", "-T", "app", "php", "artisan", "boost:mcp"],
        },
    },
}
```

- `${userHome}` is resolved by VS Code, so the absolute path to `pls` works on both macOS and Linux.
- `pls` must be installed at the default location (`~/.pls/bin/pls`) — see the
  [pls installation guide](https://github.com/canyongbs/common/blob/main/docs/how-tos/pls.md).
- The `app` container must be running (`pls up -d`), since Boost executes inside it.

#### Verifying it is running in VS Code

1. Make sure the containers are up with `pls up -d`.
2. Open the Command Palette (`Cmd+Shift+P` / `Ctrl+Shift+P`) and run **MCP: List Servers**.
3. Select **laravel-boost**. If it is not already running, choose **Start Server** (you may be prompted to trust the
   server the first time).
4. Use **Show Output** on the server to confirm it started without errors.
5. In Copilot Chat (Agent mode), open the tools picker — you should see the Boost tools (e.g. `database-schema`,
   `database-query`, `search-docs`) listed and enabled.

> Tip: If the server fails to start, confirm `~/.pls/bin/pls` exists and is on disk, that `pls up -d` has been run, and
> that you can manually run `pls exec -T app php artisan boost:mcp` from the project root without errors.

---

### Customizing container settings and Ports

Within the `.env.example` (and within the `.env` after you copy it) should exist the following variables:

```dotenv
FORWARD_DB_PORT=3306
FORWARD_DB_PORT_TEST=3309
FORWARD_REDIS_PORT=6379
FORWARD_MAILPIT_PORT=1025
FORWARD_MAILPIT_DASHBOARD_PORT=8025
```

Those variables will allow you to edit particular settings and forwarding ports for your local containers. A great
example of this usage is within the database section below.

### Accessing the Database

Within the containers, MySQL lives on port 3306. And by default it can be accessed outside of the containers on port
3308 as well.

If port 3308 is already in use on your system or you prefer to use another port,
you can set the `FORWARD_DB_PORT` in your `.env` file to whatever available
port you want.

### Storage

This application uses S3 for storage. Locally, it uses the shared RustFS instance from the
[traefik](https://github.com/canyongbs/traefik) repository, so no AWS account or credentials are needed. See
[Shared Local S3 Storage](https://github.com/canyongbs/traefik/blob/main/docs/rustfs.md) for how the service works and
for troubleshooting.

#### Start the shared Traefik environment

Before starting this application, set up and start the shared environment by following the
[Traefik setup guide](https://github.com/canyongbs/traefik/blob/main/docs/setup.md), including adding the hosts entries
for `s3.tools.cgbs.local` and `s3-console.tools.cgbs.local` and trusting the local certificate. If you already have it
set up, update it by running `git pull` and `docker compose up -d --build` in that repository.

#### Configure `.env`

The `.env.example` is already configured for RustFS. If your `.env` has different values, replace them with these, then
restart the containers with `pls stop` and `pls up -d`:

```dotenv
AWS_S3_ACCESS_KEY_ID=rustfsadmin
AWS_S3_SECRET_ACCESS_KEY=rustfsadmin
AWS_S3_DEFAULT_REGION=us-east-1
AWS_S3_BUCKET=advisingapp
AWS_S3_ENDPOINT=https://s3.tools.cgbs.local
AWS_S3_URL=https://s3.tools.cgbs.local/advisingapp
AWS_S3_USE_PATH_STYLE_ENDPOINT=true
AWS_S3_ROOT=
AWS_S3_PUBLIC_ROOT=PUBLIC
AWS_S3_VERIFY_SSL=false
```

`AWS_S3_VERIFY_SSL=false` is required because RustFS is served with the self-signed local development certificate.

Each tenant saves its own copy of the S3 configuration when it is created, so changing `.env` does not affect existing
tenants. Update them in one of these ways.

**Edit the tenant's settings, which keeps its data.** As a super admin, open **Product Integrations > Amazon S3**. In both
the **S3 Filesystem Settings** and **S3 Public Filesystem Settings** sections, set these values, leave **Root** unchanged
and save:

| Field                   | Value                                     |
| ----------------------- | ----------------------------------------- |
| Key                     | `rustfsadmin`                             |
| Secret                  | `rustfsadmin`                             |
| Region                  | `us-east-1`                               |
| Bucket                  | `advisingapp`                             |
| URL                     | `https://s3.tools.cgbs.local/advisingapp` |
| Endpoint                | `https://s3.tools.cgbs.local`             |
| Use Path Style Endpoint | On                                        |

**Or recreate the tenant, which replaces its data.** From within the `app` container, run:

```bash
php artisan tenants:create test test.advisingapp.local -y
```

Files uploaded before the change are not copied to RustFS.

#### Check that it works

1. Upload an avatar on the **Profile Information** page and save.
2. Open the RustFS console at `https://s3-console.tools.cgbs.local`, sign in with `rustfsadmin` as both the access key
   and the secret key, and open the `advisingapp` bucket.

The file should be there, in your tenant's folder. If it is not, the tenant is still using old settings.

### Queue and Scheduler

`pls up -d` will automatically start the app, worker, and scheduler services.

As the names suggest, the worker and scheduler service are dedicated services for the running of a queue worker and an
on-going schedule run process.

Having this working is useful in most use-cases. But if you want more control over when / how the queue or scheduler is
run then you can specify which services you want to turn on in the `pls up` command.

For example, if you just wanted the app service you could run `pls up app -d`. Or if you wanted the app and the
scheduler service you could run `pls up app scheduler -d`
