# Veracity OJS Plugin

An Open Journal Systems (OJS) plugin for citation checking with Veracity by Grounded AI.

## For End Users

### Installation

1. Download the plugin package (`veracity-<version>.tar.gz` or `.zip`) from the [Releases](https://github.com/groundedai/veracity-ojs-plugin/releases) page
2. In your OJS installation, go to Settings > Website > Plugins
3. Click "Upload a New Plugin"
4. Upload the downloaded plugin archive
5. Enable the Veracity plugin

### Configuration

Once installed and enabled:

1. Go to Settings > Website > Plugins > Veracity > Settings
2. Enter your Veracity API credentials:
   - **API Key**: Your Veracity service API key
3. Save the settings

The plugin will now automatically verify manuscripts submitted to your journal.

## For Developers

### Quick Start

Clone the repository and start the pre-configured testing environment:

```bash
git clone https://github.com/groundedai/veracity-ojs-plugin.git veracity-ojs
cd veracity-ojs/testingjournal
docker compose up -d
```

Access the testing journal at http://localhost:8080/testingjournal

- **Admin Username**: `admin`
- **Admin Password**: `admin123`

The Veracity plugin will be automatically mounted and ready for development.

### Development Workflow

The `plugin/` directory contains the source code. When you start the testing environment, this directory is mounted into the OJS container at `/var/www/html/plugins/generic/veracity`, allowing you to:

- Edit plugin code on your host machine
- See changes reflected immediately in the running OJS instance
- Test plugin functionality in a real OJS environment

**Note**: After making changes, you may need to clear the OJS cache (Administration > Clear Cache) or restart the container.

### Repository Structure

```
veracity-ojs/
├── plugin/              # Veracity plugin source code
│   ├── VeracityPlugin.php
│   ├── classes/        # Plugin business logic
│   ├── locale/         # Translation files
│   └── templates/      # Smarty templates for UI
│
└── testingjournal/      # Docker-based testing environment
    ├── init/           # Database initialization (25MB SQL dump)
    ├── seed-data/      # Sample manuscript files for testing
    ├── volumes/        # Persistent data and configuration
    └── docker-compose.yml
```

### Testing Environment Features

The testing environment is **fully persistent and reproducible**:

- **Pre-configured OJS**: Complete installation with a journal ready for testing
- **Sample Data**: Sample manuscript submissions included
- **Database Snapshots**: Full database dump for consistent starting state
- **Live Development**: Plugin code mounted from your local filesystem
- **Automatic Initialization**: Database and files automatically seeded on first startup

### Creating Testing Snapshots

When you make changes to the test environment that should be preserved for other developers (e.g., adding test manuscripts, configuring settings, adding users):

#### 1. Make Your Changes

Use the running OJS instance to make your changes through the web interface.

#### 2. Export Database

```bash
cd testingjournal
docker exec pkp_db_testingjournal mariadb-dump -u pkp -ptestingpassword \
  --databases pkp \
  --add-drop-database \
  --single-transaction \
  --quick \
  --lock-tables=false \
  > init/01-init.sql
```

#### 3. Export Uploaded Files

```bash
cd testingjournal
rm -rf seed-data/journals
docker cp pkp_app_testingjournal:/var/www/files/journals seed-data/
find seed-data/journals -type f  # Verify files were copied
```

#### 4. Update Config (if needed)

If you changed important OJS configuration settings:

```bash
cd testingjournal
docker cp pkp_app_testingjournal:/var/www/html/config.inc.php volumes/config/pkp.config.inc.php
grep "installed = On" volumes/config/pkp.config.inc.php  # Verify
```

#### 5. Commit and Test

```bash
git add init/01-init.sql seed-data/
git add volumes/config/pkp.config.inc.php  # Only if updated
git commit -m "Update testing snapshot: [describe changes]"
git push
```

Verify the snapshot works:

```bash
cd testingjournal
docker compose down -v
rm -rf volumes/db/* volumes/private/* volumes/public/* volumes/logs/*
docker compose up -d
sleep 30
curl -I http://localhost:8080/testingjournal
```

### Resetting the Test Environment

To start fresh with the original snapshot:

```bash
cd testingjournal
docker compose down -v
rm -rf volumes/db/* volumes/private/* volumes/public/* volumes/logs/*
docker compose up -d
```

The database and files will automatically reinitialize from the committed snapshots in `init/` and `seed-data/`.

## Requirements

- Docker and Docker Compose
- Git
- At least 2GB free disk space (for database and files)

## Troubleshooting

### Testing environment won't start

Ensure Docker is running and ports 8080/443 are available:

```bash
docker ps
lsof -i :8080
```

### Database not initializing

The database only initializes from the SQL dump when the `volumes/db/` directory is empty:

```bash
cd testingjournal
docker compose down -v
rm -rf volumes/db/*
docker compose up -d
```

### Plugin not appearing in OJS

Verify the plugin directory structure:

```bash
ls -la plugin/
# Should contain VeracityPlugin.php
```

### Changes not reflected

If you modify plugin code but don't see changes:

1. Clear the OJS cache: In OJS admin, go to Administration > Clear Cache
2. Restart the container: `docker compose restart app`

## Releasing a New Version

GitHub Actions automatically builds, verifies, and publishes OJS plugin packages (`.tar.gz`, `.zip`, and `SHA256SUMS.txt`) whenever a version tag is pushed:

1. Update `<release>` (4-part OJS format, e.g. `1.0.1.0`) and `<date>` in [plugin/version.xml](plugin/version.xml).
2. Commit and push to `main` (CI automatically runs PHP 8.2–8.4 lint, package checks, and repo hygiene checks).
3. Tag and push the matching release tag:
   ```bash
   git tag v1.0.1
   git push origin v1.0.1
   ```

You can also build packages locally at any time with:

```bash
python3 scripts/package-plugin.py --out-dir dist
```

## Documentation

- [Plugin README](plugin/README.md) - Plugin-specific documentation
