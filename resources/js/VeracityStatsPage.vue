<template>
  <div class="veracityStats">
    <header class="veracityStats__header">
      <h1>
        {{ t("plugins.generic.veracity.stats.title") }}
        <Spinner v-if="isLoading" />
      </h1>
      <PkpDateRange
        unique-id="veracity-stats-date-range"
        :date-start="dateStart"
        date-start-min="2001-01-01"
        :date-end="dateEnd"
        :date-end-max="today"
        :options="dateRangeOptions"
        :date-range-label="t('stats.dateRange')"
        :date-format-instructions-label="t('stats.dateRange.instructions')"
        :change-date-range-label="t('stats.dateRange.change')"
        :since-date-label="t('stats.dateRange.sinceDate')"
        :until-date-label="t('stats.dateRange.untilDate')"
        :all-dates-label="t('stats.dateRange.allDates')"
        :custom-range-label="t('stats.dateRange.customRange')"
        :from-date-label="t('stats.dateRange.from')"
        :to-date-label="t('stats.dateRange.to')"
        :apply-label="t('stats.dateRange.apply')"
        :invalid-date-label="t('stats.dateRange.invalidDate')"
        :date-does-not-exist-label="t('stats.dateRange.dateDoesNotExist')"
        :invalid-date-range-label="t('stats.dateRange.invalidDateRange')"
        :invalid-end-date-max-label="t('stats.dateRange.invalidEndDateMax')"
        :invalid-start-date-min-label="t('stats.dateRange.invalidStartDateMin')"
        @set-range="setDateRange"
      />
    </header>

    <template v-if="stats">
      <p
        v-if="stats.usage.warning"
        :class="`veracityUsageWarning veracityUsageWarning--${stats.usage.warning.status}`"
      >
        {{ stats.usage.warning.message }}
      </p>

      <section class="pkpStats__graph veracityStats__graph">
        <div class="pkpStats__graphHeader veracityStats__graphHeader">
          <div class="pkpStats__graphSelector">
            <PkpButton
              v-for="{ name, label } in metrics"
              :key="name"
              :aria-pressed="metric.name === name"
              aria-describedby="veracity-stats-graph-title"
              @click="metricName = name"
            >
              {{ label }}
            </PkpButton>
          </div>
          <h2 id="veracity-stats-graph-title">{{ stats.currentYear.year }}</h2>
        </div>
        <div class="sr-only">
          <table aria-live="polite">
            <caption>{{ metric.label }}, {{ stats.currentYear.year }}</caption>
            <thead>
              <tr>
                <th scope="col">{{ t("plugins.generic.veracity.stats.month") }}</th>
                <th scope="col">{{ metric.label }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="month in stats.currentYear.months" :key="month.label">
                <th scope="row">{{ month.label }}</th>
                <td>{{ month.summary?.[metric.name] ?? "—" }}</td>
              </tr>
            </tbody>
          </table>
        </div>
        <PkpLineChart :chart-data="chartData" :chart-options="chartOptions" />
      </section>

      <section class="veracityCheck">
        <header class="veracityCheck__header">
          <h2 class="veracityCheck__title">{{ t("plugins.generic.veracity.stats.quality") }}</h2>
        </header>
        <div class="veracityCheck__body" aria-live="polite">
          <p>{{ t("plugins.generic.veracity.stats.qualityDescription") }}</p>
          <p v-if="isCollecting" class="veracityStats__note">
            {{ t("plugins.generic.veracity.stats.collecting") }}
          </p>
          <p v-else-if="stats.pending" class="veracityStats__note">
            {{ t("plugins.generic.veracity.stats.pending", { count: stats.pending }) }}
          </p>

          <dl class="veracityCheck__counts veracityStats__counts">
            <div v-for="tile in qualityTiles" :key="tile.label" class="veracityCheck__count">
              <dt>{{ tile.label }}</dt>
              <dd>
                {{ tile.value }}
                <span v-if="tile.detail" class="veracityCheck__detail">{{ tile.detail }}</span>
              </dd>
            </div>
          </dl>

          <p v-if="stats.summary.labels.length" class="veracityStats__labels">
            {{ t("plugins.generic.veracity.stats.scoreLabels") }}
            <span v-for="{ label, count } in stats.summary.labels" :key="label" class="veracityCheck__label">
              {{ label }}: {{ count }}
            </span>
          </p>

          <p v-if="!stats.summary.checked">{{ t("plugins.generic.veracity.stats.none") }}</p>

          <template v-if="stats.months.length">
            <div class="veracityStats__tableHeader">
              <h3 class="veracityStats__heading">{{ t("plugins.generic.veracity.stats.byMonth") }}</h3>
              <PkpButton @click="downloadMonths">{{ t("common.downloadReport") }}</PkpButton>
            </div>
            <div class="veracityCheck__tableWrapper">
              <table class="veracityCheck__table">
                <thead>
                  <tr>
                    <th scope="col">{{ t("plugins.generic.veracity.stats.month") }}</th>
                    <th scope="col">{{ t("plugins.generic.veracity.stats.received") }}</th>
                    <th scope="col">{{ t("plugins.generic.veracity.stats.checked") }}</th>
                    <th scope="col">{{ t("plugins.generic.veracity.stats.averageScore") }}</th>
                    <th scope="col">{{ t("plugins.generic.veracity.stats.averageIssues") }}</th>
                    <th scope="col">{{ t("plugins.generic.veracity.check.sourcesFound") }}</th>
                    <th scope="col">{{ t("plugins.generic.veracity.usage.checksSent") }}</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="month in activeMonths" :key="month.label">
                    <th scope="row">{{ month.label }}</th>
                    <td>{{ month.received }}</td>
                    <td>{{ month.checked }}</td>
                    <td>{{ month.averageScore ?? "—" }}</td>
                    <td>{{ month.averageIssues ?? "—" }}</td>
                    <td>{{ percentage(month.sourcesFoundPercentage) }}</td>
                    <td>{{ month.checksSent }}</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </template>

          <template v-if="stats.submissions?.length">
            <div class="veracityStats__tableHeader">
              <h3 class="veracityStats__heading">{{ t("plugins.generic.veracity.stats.submissions") }}</h3>
              <PkpButton @click="downloadSubmissions">{{ t("common.downloadReport") }}</PkpButton>
            </div>
            <div class="veracityCheck__tableWrapper">
              <table class="veracityCheck__table">
                <thead>
                  <tr>
                    <th scope="col">{{ t("plugins.generic.veracity.stats.submission") }}</th>
                    <th scope="col">{{ t("plugins.generic.veracity.stats.received") }}</th>
                    <th scope="col">{{ t("plugins.generic.veracity.stats.score") }}</th>
                    <th scope="col">{{ t("plugins.generic.veracity.stats.issues") }}</th>
                    <th scope="col">{{ t("plugins.generic.veracity.stats.references") }}</th>
                    <th scope="col">{{ t("plugins.generic.veracity.check.sourcesFound") }}</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="submission in submissionsOnPage" :key="submission.id">
                    <th scope="row">
                      <a :href="submissionUrl(submission.id)">{{ submission.id }} {{ submission.title }}</a>
                    </th>
                    <td class="veracityStats__date">{{ submission.dateReceived }}</td>
                    <td class="veracityStats__date">
                      {{ submission.score ?? "—" }}
                      <span v-if="submission.scoreLabel" class="veracityCheck__label">{{ submission.scoreLabel }}</span>
                    </td>
                    <td>{{ submission.issues }}</td>
                    <td>{{ submission.references ?? "—" }}</td>
                    <td>{{ percentage(submission.sourcesFoundPercentage) }}</td>
                  </tr>
                </tbody>
              </table>
            </div>
            <PkpPagination
              v-if="lastPage > 1"
              id="veracity-stats-pagination"
              :current-page="page"
              :last-page="lastPage"
              @set-page="(newPage) => (page = newPage)"
            />
          </template>
        </div>
      </section>

      <section class="veracityCheck">
        <header class="veracityCheck__header">
          <h2 class="veracityCheck__title">{{ t("plugins.generic.veracity.usage.title") }}</h2>
        </header>
        <div class="veracityCheck__body">
          <p>{{ t("plugins.generic.veracity.usage.description") }}</p>
          <dl class="veracityCheck__counts">
            <div v-for="tile in usageTiles" :key="tile.label" class="veracityCheck__count">
              <dt>{{ tile.label }}</dt>
              <dd>{{ tile.value }}</dd>
            </div>
          </dl>
          <p v-if="stats.usage.quota">{{ t("plugins.generic.veracity.usage.reset") }}</p>
          <div class="veracityCheck__tableWrapper">
            <table class="veracityCheck__table">
              <thead>
                <tr>
                  <th scope="col">{{ t("plugins.generic.veracity.usage.year") }}</th>
                  <th scope="col">{{ t("plugins.generic.veracity.usage.checksSent") }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="[year, count] in usageYears" :key="year">
                  <th scope="row">{{ year }}</th>
                  <td>{{ count }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </section>
    </template>
  </div>
</template>

<script setup>
import { computed, ref } from "vue";
import "../css/VeracityStatsPage.css";
import { downloadCsv } from "./csv.js";

const SUBMISSIONS_PER_PAGE = 25;

const { t } = pkp.modules.useLocalize.useLocalize();

const today = daysAgo(0);
const dateRangeOptions = [
  { value: "last30Days", dateStart: daysAgo(30), dateEnd: today, label: t("stats.dateRange.last30Days") },
  { value: "last90Days", dateStart: daysAgo(90), dateEnd: today, label: t("stats.dateRange.last90Days") },
  { value: "last12Months", dateStart: daysAgo(365), dateEnd: today, label: t("stats.dateRange.last12Months") },
  { value: "allDates", dateStart: "", dateEnd: "", label: t("stats.dateRange.allDates") },
];

const dateStart = ref(daysAgo(365));
const dateEnd = ref(today);
const page = ref(1);
const metricName = ref("averageScore");
const isCollecting = ref(false);
const skip = ref(0);

const { apiUrl } = pkp.modules.useUrl.useUrl("veracityStats");
const { apiUrl: collectUrl } = pkp.modules.useUrl.useUrl("veracityStats/results");
const { pageUrl } = pkp.modules.useUrl.useUrl("dashboard/editorial");
const {
  data: stats,
  isLoading,
  fetch,
} = pkp.modules.useFetch.useFetch(apiUrl, {
  query: computed(() => ({ dateStart: dateStart.value, dateEnd: dateEnd.value })),
});
const { data: batch, fetch: collectBatch } = pkp.modules.useFetch.useFetch(collectUrl, {
  method: "POST",
  query: computed(() => ({ skip: skip.value })),
  onError: () => true,
});

const qualityTiles = computed(() => {
  const { received, checked, failed, averageScore, averageIssues, references, sourcesFoundPercentage } =
    stats.value.summary;

  return [
    {
      label: t("plugins.generic.veracity.stats.submissionsChecked"),
      value: checked,
      detail: t("plugins.generic.veracity.stats.ofReceived", { count: received }),
    },
    { label: t("plugins.generic.veracity.stats.averageScore"), value: averageScore ?? "—" },
    { label: t("plugins.generic.veracity.stats.averageIssues"), value: averageIssues ?? "—" },
    { label: t("plugins.generic.veracity.check.referencesChecked"), value: references },
    { label: t("plugins.generic.veracity.check.sourcesFound"), value: percentage(sourcesFoundPercentage) },
    { label: t("plugins.generic.veracity.stats.failed"), value: failed },
  ];
});

const usageTiles = computed(() => {
  const { thisYear, allTime, quota, remaining } = stats.value.usage;

  return [
    { label: t("plugins.generic.veracity.usage.thisYear"), value: thisYear },
    { label: t("plugins.generic.veracity.usage.allTime"), value: allTime },
    { label: t("plugins.generic.veracity.settings.yearlyQuota"), value: quota },
    { label: t("plugins.generic.veracity.usage.remaining"), value: remaining },
  ].filter((tile) => tile.value !== null);
});

/** Checks sent per year, most recent first: objects always list numeric keys in ascending order. */
const usageYears = computed(() => Object.entries(stats.value.usage.years).reverse());

/** The months with at least one check, to keep the table short over long periods. */
const activeMonths = computed(() =>
  stats.value.months.filter((month) => month.checked || month.failed || month.checksSent),
);

/** The measures the graph can show: name is the property of the monthly summary, max the top of a fixed scale. */
const metrics = [
  { name: "averageScore", label: t("plugins.generic.veracity.stats.averageScore"), max: 100 },
  { name: "references", label: t("plugins.generic.veracity.check.referencesChecked") },
  { name: "checked", label: t("plugins.generic.veracity.stats.submissionsChecked") },
  { name: "averageIssues", label: t("plugins.generic.veracity.stats.averageIssues") },
  { name: "sourcesFoundPercentage", label: t("plugins.generic.veracity.stats.sourcesFoundPercentage"), max: 100 },
];
const metric = computed(() => metrics.find(({ name }) => name === metricName.value));

const chartData = computed(() => ({
  labels: stats.value.currentYear.months.map((month) => month.label),
  datasets: [
    {
      label: metric.value.label,
      data: stats.value.currentYear.months.map((month) => month.summary?.[metricName.value] ?? null),
      spanGaps: true,
    },
  ],
}));

/**
 * The axes of PkpLineChart, with all twelve months and a scale that starts at 0.
 * They are repeated in full because its options are replaced, not merged.
 */
const chartOptions = computed(() => ({
  scales: {
    x: {
      ticks: { color: "rgba(255, 255, 255, 0.85)", font: { weight: 700 }, padding: 8, maxRotation: 0 },
    },
    y: {
      min: 0,
      suggestedMax: metric.value.max ?? 5,
      grid: { color: "#006798", drawTicks: false },
      border: { dash: [1, 10] },
      ticks: { color: "rgba(255, 255, 255, 0.85)", padding: 7 },
    },
  },
}));

const lastPage = computed(() => Math.ceil(stats.value.submissions.length / SUBMISSIONS_PER_PAGE));
const submissionsOnPage = computed(() =>
  stats.value.submissions.slice((page.value - 1) * SUBMISSIONS_PER_PAGE, page.value * SUBMISSIONS_PER_PAGE),
);

/** The local date a number of days ago, as YYYY-MM-DD. */
function daysAgo(days) {
  const date = new Date();
  date.setDate(date.getDate() - days);

  return [date.getFullYear(), date.getMonth() + 1, date.getDate()]
    .map((part) => String(part).padStart(2, "0"))
    .join("-");
}

function percentage(value) {
  return value === null ? "—" : `${value}%`;
}

function submissionUrl(submissionId) {
  return `${pageUrl.value}?workflowSubmissionId=${submissionId}`;
}

/** The file name of a report, with the dates it covers. */
function reportName(report) {
  const dates = [dateStart.value, dateEnd.value].filter(Boolean).join("_");

  return `veracity-${report}-${dates || "all-dates"}.csv`;
}

function downloadMonths() {
  downloadCsv(reportName("months"), [
    [
      t("plugins.generic.veracity.stats.month"),
      t("plugins.generic.veracity.stats.received"),
      t("plugins.generic.veracity.stats.checked"),
      t("plugins.generic.veracity.stats.failed"),
      t("plugins.generic.veracity.stats.averageScore"),
      t("plugins.generic.veracity.stats.averageIssues"),
      t("plugins.generic.veracity.check.referencesChecked"),
      t("plugins.generic.veracity.stats.sourcesFoundPercentage"),
      t("plugins.generic.veracity.usage.checksSent"),
    ],
    ...activeMonths.value.map((month) => [
      month.label,
      month.received,
      month.checked,
      month.failed,
      month.averageScore,
      month.averageIssues,
      month.references,
      month.sourcesFoundPercentage,
      month.checksSent,
    ]),
  ]);
}

/** Every submission of the period, not only those of the page shown. */
function downloadSubmissions() {
  downloadCsv(reportName("submissions"), [
    [
      t("common.id"),
      t("plugins.generic.veracity.stats.submission"),
      t("plugins.generic.veracity.stats.received"),
      t("plugins.generic.veracity.stats.score"),
      t("plugins.generic.veracity.stats.scoreLabels"),
      t("plugins.generic.veracity.stats.issues"),
      t("plugins.generic.veracity.stats.references"),
      t("plugins.generic.veracity.stats.sourcesFoundPercentage"),
      t("common.url"),
    ],
    ...stats.value.submissions.map((submission) => [
      submission.id,
      submission.title,
      submission.dateReceived,
      submission.score,
      submission.scoreLabel,
      submission.issues,
      submission.references,
      submission.sourcesFoundPercentage,
      submissionUrl(submission.id),
    ]),
  ]);
}

async function setDateRange(newDateStart, newDateEnd) {
  dateStart.value = newDateStart;
  dateEnd.value = newDateEnd;
  page.value = 1;
  await fetch();
}

/**
 * Show the statistics, then have the server store the results it does not know yet,
 * batch by batch, and show them again if there were any.
 * A check still without a result is skipped in the next batches.
 */
async function load() {
  await fetch();
  if (!stats.value?.pending) {
    return;
  }

  isCollecting.value = true;
  let collected = 0;
  do {
    batch.value = null;
    await collectBatch();
    collected += batch.value?.collected ?? 0;
    skip.value += (batch.value?.tried ?? 0) - (batch.value?.collected ?? 0);
  } while (batch.value?.tried);

  if (collected) {
    await fetch();
  }
  isCollecting.value = false;
}

load();
</script>
