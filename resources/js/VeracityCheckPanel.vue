<template>
  <section class="veracityCheck">
    <h2 class="veracityCheck__title">{{ t("plugins.generic.veracity.check.title") }}</h2>
    <div v-if="check" class="veracityCheck__body">
      <p :class="`veracityCheck__status veracityCheck__status--${check.status}`">
        <span class="veracityCheck__light" aria-hidden="true" />
        {{ t(`plugins.generic.veracity.check.status.${check.status}`) }}
      </p>

      <p v-if="check.fileName" class="veracityCheck__document">
        {{ t("plugins.generic.veracity.check.documentSent") }}
        <a v-if="check.fileUrl" :href="check.fileUrl">{{ check.fileName }}</a>
        <template v-else>{{ check.fileName }}</template>
      </p>

      <dl v-if="check.status === 'completed'" class="veracityCheck__counts">
        <div class="veracityCheck__count veracityCheck__count--overall">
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
import "../css/VeracityCheckPanel.css";

const props = defineProps({ submissionId: { type: Number, required: true } });

const { t } = pkp.modules.useLocalize.useLocalize();
const { apiUrl } = pkp.modules.useUrl.useUrl(`veracity/${props.submissionId}`);
const { data: check, fetch } = pkp.modules.useFetch.useFetch(apiUrl);
fetch();
</script>
