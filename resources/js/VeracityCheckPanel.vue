<template>
  <section class="veracityCheck">
    <header class="veracityCheck__header">
      <h2 class="veracityCheck__title">
        <img
          class="veracityCheck__logo"
          src="https://groundedai.company/veracity/logo_1.svg"
          alt=""
          aria-hidden="true"
        />
        {{ t("plugins.generic.veracity.check.title") }}
      </h2>
      <div v-if="check && (check.status !== 'notRun' || triggerMode === TriggerMode.MANUAL)" class="veracityCheck__run">
        <Spinner v-if="isRunning" />
        <PkpButton :is-primary="check.status === 'notRun'" :is-disabled="check.status === 'processing'" @click="runCheck">
          {{ t(`plugins.generic.veracity.check.${check.status === "notRun" ? "run" : "retry"}`) }}
        </PkpButton>
      </div>
    </header>
    <div v-if="check" class="veracityCheck__body">
      <p :class="`veracityCheck__status veracityCheck__status--${check.status}`">
        <span class="veracityCheck__light" aria-hidden="true" />
        {{ t(`plugins.generic.veracity.check.status.${check.status}`) }}
      </p>

      <p
        v-if="latestCheck?.usageWarning"
        :class="`veracityUsageWarning veracityUsageWarning--${latestCheck.usageWarning.status}`"
      >
        {{ latestCheck.usageWarning.message }}
      </p>

      <p v-if="!isRunning && runError?.error" class="veracityCheck__error">{{ runError.error }}</p>

      <p v-if="check.fileName" class="veracityCheck__document">
        {{ t("plugins.generic.veracity.check.documentSent") }}
        <a v-if="check.fileUrl" :href="check.fileUrl">{{ check.fileName }}</a>
        <template v-else>{{ check.fileName }}</template>
      </p>

      <dl v-if="check.status === 'completed'" class="veracityCheck__counts">
        <div class="veracityCheck__count">
          <dt>{{ t("plugins.generic.veracity.check.overallScore") }}</dt>
          <dd>
            {{ check.overallScore ?? "—" }}
            <span v-if="check.scoreLabel" class="veracityCheck__label">{{ check.scoreLabel }}</span>
          </dd>
        </div>
        <div class="veracityCheck__count veracityCheck__count--issues">
          <dt>{{ t("plugins.generic.veracity.check.issuesFound") }}</dt>
          <dd>{{ check.issues }}</dd>
        </div>
        <div class="veracityCheck__count">
          <dt>{{ t("plugins.generic.veracity.check.referencesChecked") }}</dt>
          <dd>{{ check.references ?? "—" }}</dd>
        </div>
        <div class="veracityCheck__count">
          <dt>{{ t("plugins.generic.veracity.check.sourcesFound") }}</dt>
          <dd>
            {{ check.sourcesFound ?? "—" }}
            <span v-if="check.sourcesFoundPercentage != null" class="veracityCheck__detail">
              ({{ check.sourcesFoundPercentage }}%)
            </span>
          </dd>
        </div>
      </dl>

      <div v-if="check.authors?.length" class="veracityCheck__tableWrapper">
        <table class="veracityCheck__table">
          <thead>
            <tr>
              <th scope="col">{{ t("plugins.generic.veracity.check.author") }}</th>
              <th scope="col">{{ t("plugins.generic.veracity.check.orcid") }}</th>
              <th scope="col">{{ t("plugins.generic.veracity.check.retractions") }}</th>
              <th scope="col">{{ t("plugins.generic.veracity.check.ownReferences") }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(author, index) in check.authors" :key="index">
              <th scope="row">
                {{ author.name }}
                <template v-if="author.isCorresponding">
                  {{ t("plugins.generic.veracity.check.corresponding") }}
                </template>
              </th>
              <td>
                <span :class="`veracityCheck__orcid veracityCheck__orcid--${author.orcidStatus}`">
                  {{ t(`plugins.generic.veracity.check.orcid.${author.orcidStatus}`) }}
                </span>
              </td>
              <td>{{ author.retractions ?? "—" }}</td>
              <td>{{ author.references ?? "—" }}</td>
            </tr>
          </tbody>
        </table>
      </div>

      <p v-if="check.error" class="veracityCheck__error">{{ check.error }}</p>

      <a
        v-if="check.reportUrl"
        class="veracityCheck__report"
        :href="check.reportUrl"
        target="_blank"
        rel="noopener noreferrer"
      >
        {{ t("plugins.generic.veracity.check.viewReport") }}
        <span class="sr-only">{{ t("plugins.generic.veracity.check.opensInNewTab") }}</span>
        <svg class="veracityCheck__externalIcon" viewBox="0 0 16 16" aria-hidden="true" focusable="false">
          <path d="M6 3h7v7M13 3 4 12" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" />
        </svg>
      </a>
    </div>
  </section>
</template>

<script setup>
import { computed, onUnmounted } from "vue";
import "../css/VeracityCheckPanel.css";
import { TriggerMode } from "./enums/TriggerMode.js";

const POLL_INTERVAL_MS = 10000;

const props = defineProps({
  submissionId: { type: Number, required: true },
  triggerMode: { type: String, required: true },
});

const { t } = pkp.modules.useLocalize.useLocalize();
const { apiUrl } = pkp.modules.useUrl.useUrl(`veracity/${props.submissionId}`);
const { data: latestCheck, fetch } = pkp.modules.useFetch.useFetch(apiUrl);
const {
  data: runResult,
  validationError: runError,
  isLoading: isRunning,
  fetch: run,
} = pkp.modules.useFetch.useFetch(apiUrl, { method: "POST", expectValidationError: true });
const {
  data: update,
  isLoading: isPolling,
  fetch: fetchUpdate,
} = pkp.modules.useFetch.useFetch(apiUrl, { onError: () => true });

/**
 * The check to display: processing, without the previous results, while the
 * manuscript is being sent.
 */
const check = computed(() => (isRunning.value ? { status: "processing" } : latestCheck.value));

/**
 * Send the latest manuscript file to Veracity, for a first run or a retry.
 * If it could not be sent, the previous check stays in place.
 */
async function runCheck() {
  await run();
  if (runResult.value) {
    latestCheck.value = runResult.value;
  }
}

/**
 * Refresh a processing check, so the panel shows the results once Veracity is done.
 * A failed request is ignored: the next poll tries again.
 */
async function pollCheck() {
  if (latestCheck.value?.status !== "processing" || isPolling.value) {
    return;
  }

  await fetchUpdate();
  if (update.value) {
    latestCheck.value = update.value;
  }
}

const pollTimer = setInterval(pollCheck, POLL_INTERVAL_MS);
onUnmounted(() => clearInterval(pollTimer));

fetch();
</script>
