# Veracity OJS Plugin

An Open Journal Systems (OJS) generic plugin for automated citation checking on manuscript submissions with Veracity by Grounded AI.

## Requirements

- **OJS**: 3.5+
- **PHP**: 8.2 or higher with the `curl` extension
- **Veracity API Key**: Contact `support@groundedai.company` to obtain an API key
- **Supported Manuscript Formats**: PDF, DOC, DOCX, TXT, RTF, ODT

## Installation

### Option 1: Upload via OJS Admin UI (Recommended)

1. Download the latest `veracity-<version>.tar.gz` (or `.zip`) package from the [Releases](https://github.com/groundedai/veracity-ojs-plugin/releases) page.
2. In your OJS installation, go to **Settings > Website > Plugins**.
3. Click **Upload a New Plugin** and upload the downloaded archive.
4. Enable **Veracity** under **Generic Plugins**.

### Option 2: Clone Directly into OJS

```bash
cd /path/to/ojs/plugins/generic
git clone https://github.com/groundedai/veracity-ojs-plugin.git veracity
```

Then enable **Veracity** under **Settings > Website > Plugins** in OJS.

## Configuration

1. Go to **Settings > Website > Plugins > Veracity > Settings**.
2. Enter your **Veracity API Key**.
3. Choose a **Trigger mode**:
   - **Automatic** (default): each manuscript is sent to Veracity as soon as it is uploaded.
   - **Manual**: nothing is sent on upload. Staff start the check with the **Run check** button in the Veracity Check panel.
4. Optionally enter a **Yearly quota**: the number of checks in your Veracity subscription. Leave it empty for no quota warnings.
5. Click **Save**.

The trigger mode is set to Automatic when the plugin is first enabled for a journal, and is kept if the plugin is disabled and enabled again.

## How It Works

1. **Manuscript Upload**: When an author uploads a manuscript file during submission (file stage `2`), the plugin intercepts `SubmissionFile::add`. In Manual trigger mode it stops here.
2. **Manual Run**: In Manual trigger mode, staff click **Run check** in the Veracity Check panel. This calls `POST api/v1/veracity/{submissionId}`, which sends the submission's most recently updated manuscript file in the same way as an upload.
   **Run Again**: once a check has completed or failed, staff can click **Run again** at the top right of the panel, in either trigger mode. It makes the same call, so a newer version of the manuscript is picked up. The panel goes back to *Processing* and refreshes every 10 seconds until the new check is done.
3. **API Submission**: The manuscript is uploaded to `POST https://veracity.groundedai.company/api/v0.1/files/process` using `X-Api-Key` authentication, a deterministic `file_id` (`ojs-s{submission}-f{file}-r{revision}-st{stage}`), and comma-separated submission contributors in `document_authors` when set.
4. **Mapping Storage**: Transaction IDs, file IDs, and report URLs are saved per journal in `plugin_settings`.
5. **Veracity Check panel**: In the submission stage of the workflow, staff (managers, section editors, assistants) see a panel between *Submission Files* and *Pre-Review Discussions* with the run status, a link to the document sent, the overall score, issues found, references checked, sources found, a table of authors (ORCID status held by OJS, possible previous retractions, and references to their own work), a link to the full report, or the error message. It reads `GET api/v1/veracity/{submissionId}`, which asks the Veracity API server-side so the API key never reaches the browser.
6. **Statistics**: **Statistics > Veracity** has three parts, for managers and section editors.
   - **Graph** of the current year by month, for the submissions received: average score, references checked, submissions checked, issues per submission or percentage of sources found.
   - **Quality of submissions**, for the submissions received in the chosen period: average score, issues per submission, references checked, sources found, a table by month and, for managers only, the list of submissions with the lowest scores first. Each submission counts once, with its latest completed check. Both tables can be downloaded as CSV reports.
   - **Veracity usage**: the checks sent this calendar year, each earlier year and all time. Every check the API accepts is counted, including each **Run again**; rejected files are not. The plugin settings show a summary. The plugin keeps this count itself because the Veracity API does not report usage or quotas, so checks made with the same API key outside this journal are not included.

   Each check and its result are saved per journal in `plugin_settings`. A result is saved when staff open the Veracity Check panel; opening the statistics page gets the missing ones from Veracity. For checks sent before this feature was added, only the latest one per file is known.
7. **Quota warning**: when a yearly quota is set, a warning appears from 80% of it, and a stronger one once it is reached, in the Veracity Check panel, on **Statistics > Veracity** and in the plugin settings. Checks are never blocked. Years run from January to December.

## Repository Structure

```text
veracity-ojs-plugin/
├── VeracityPlugin.php         # Main OJS GenericPlugin class
├── version.xml                # OJS plugin metadata
├── classes/
│   ├── Api/CheckController.php # Check panel API (GET status, POST run or run again)
│   ├── Api/StatsController.php # Statistics page API
│   ├── Api/VeracityClient.php # Reads check results from the Veracity API
│   ├── Constants.php          # API & setting constants
│   ├── enums/TriggerMode.php  # Automatic / Manual trigger mode
│   ├── ManuscriptHandler.php  # Submission file upload & Veracity API client
│   ├── CheckLog.php           # Checks sent by each journal, with their results
│   ├── ResultCollector.php    # Gets missing results from Veracity
│   ├── QualityStats.php       # Quality of the submissions received in a period
│   ├── UsageTracker.php       # Checks sent per year, against the yearly quota
│   ├── UsageStatsHandler.php  # Veracity page in the Statistics menu
│   └── Settings/              # Plugin settings UI & form handlers
├── resources/                 # Vue components, CSS and JS enums for the workflow panel and statistics page (built to public/build)
├── registry/                  # UI locale keys exposed to the Vue panel
├── locale/en/locale.po        # English translations
├── templates/                 # Smarty templates (settings modal, statistics page)
├── docs/COPYING               # GNU GPL v3 license
└── scripts/package-plugin.py  # Build uploadable .tar.gz / .zip archives
```

## Troubleshooting

- **Check OJS error logs** for messages prefixed with `Veracity:`.
- **Changes not reflected**: Clear the OJS cache (**Administration > Clear Data Caches / Clear Template Cache**).
- **401 Unauthorized**: Verify your API key in **Settings > Website > Plugins > Veracity > Settings**.

## Releasing a New Version

GitHub Actions automatically lints, packages, verifies, and publishes `.tar.gz`, `.zip`, and `SHA256SUMS.txt` assets whenever a version tag is pushed:

1. Update `<release>` (4-part OJS format, e.g. `1.0.1.0`) and `<date>` in [version.xml](version.xml).
2. Open a PR to `main` and merge once CI passes.
3. Tag and push the matching release tag:
   ```bash
   git tag v1.0.1
   git push origin v1.0.1
   ```

The workflow panel is a Vue component. After changing `resources/`, rebuild and commit `public/build/`:

```bash
npm install
npm run build
```

To build packages locally:

```bash
python3 scripts/package-plugin.py --out-dir dist
```

## License

Distributed under the GNU General Public License v3.0. See [LICENSE](LICENSE) for details.
