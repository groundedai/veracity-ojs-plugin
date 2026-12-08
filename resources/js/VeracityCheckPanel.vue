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
        <span class="veracityCheck__srOnly">{{ t("plugins.generic.veracity.check.opensInNewTab") }}</span>
        <svg class="veracityCheck__externalIcon" viewBox="0 0 16 16" aria-hidden="true" focusable="false">
          <path d="M6 3h7v7M13 3 4 12" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" />
        </svg>
      </a>
    </div>
  </section>
</template>

<script setup>
const props = defineProps({ submissionId: { type: Number, required: true } });

const { t } = pkp.modules.useLocalize.useLocalize();
const { apiUrl } = pkp.modules.useUrl.useUrl(`veracity/${props.submissionId}`);
const { data: check, fetch } = pkp.modules.useFetch.useFetch(apiUrl);
fetch();
</script>

<style>
.veracityCheck {
  container-type: inline-size;
  border: 1px solid #ddd;
  border-radius: 4px;
  background: #fff;
}
.veracityCheck__title {
  margin: 0;
  padding: 1rem;
  border-bottom: 1px solid #ddd;
  font-size: 1rem;
  font-weight: 700;
}
.veracityCheck__body {
  display: flex;
  flex-direction: column;
  gap: 0.75rem;
  padding: 1rem;
}
.veracityCheck__body p {
  margin: 0;
}
.veracityCheck__status {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  padding: 0.5rem 0.75rem;
  border-radius: 4px;
  font-weight: 700;
  background: #f3f4f6;
}
.veracityCheck__light {
  width: 0.75rem;
  height: 0.75rem;
  border-radius: 50%;
  background: #8a8f98;
}
.veracityCheck__status--processing {
  color: #a0450b;
  background: #fff5eb;
}
.veracityCheck__status--processing .veracityCheck__light {
  background: #c2570c;
}
.veracityCheck__status--completed {
  color: #00663b;
  background: #eaf6ef;
}
.veracityCheck__status--completed .veracityCheck__light {
  background: #00804a;
}
.veracityCheck__status--failed {
  color: #b3261e;
  background: #fdecea;
}
.veracityCheck__status--failed .veracityCheck__light {
  background: #c62828;
}
.veracityCheck__document {
  padding: 0.5rem 0.75rem;
  border: 1px dashed #ccc;
  border-radius: 4px;
}
.veracityCheck__counts {
  display: grid;
  grid-template-columns: repeat(2, 1fr);
  gap: 0.5rem;
  margin: 0;
}
.veracityCheck__count {
  padding: 0.5rem 0.75rem;
  border: 1px solid #ddd;
  border-radius: 4px;
}
.veracityCheck__count dt {
  font-size: 0.875rem;
}
.veracityCheck__count dd {
  margin: 0;
  font-size: 1.25rem;
  font-weight: 700;
}
.veracityCheck__count--overall {
  grid-column: 1 / -1;
}
/* Enough room: all tiles on one line. */
@container (min-width: 48rem) {
  .veracityCheck__counts {
    grid-template-columns: repeat(4, 1fr);
  }
  .veracityCheck__count--overall {
    grid-column: auto;
  }
}
.veracityCheck__label {
  margin-left: 0.5rem;
  padding: 0.125rem 0.5rem;
  border-radius: 999px;
  font-size: 0.875rem;
  vertical-align: middle;
  background: #f3f4f6;
}
.veracityCheck__detail {
  font-size: 0.875rem;
  font-weight: 400;
}
.veracityCheck__count--issues {
  color: #a0450b;
  background: #fff5eb;
  border-color: #f3c999;
}
.veracityCheck__error {
  padding: 0.5rem 0.75rem;
  border-radius: 4px;
  color: #b3261e;
  background: #fdecea;
}
.veracityCheck__report {
  display: inline-flex;
  align-items: center;
  gap: 0.25rem;
  align-self: flex-end;
}
.veracityCheck__externalIcon {
  width: 0.875em;
  height: 0.875em;
  flex-shrink: 0;
}
.veracityCheck__srOnly {
  position: absolute;
  width: 1px;
  height: 1px;
  padding: 0;
  margin: -1px;
  overflow: hidden;
  clip: rect(0, 0, 0, 0);
  white-space: nowrap;
  border: 0;
}
</style>
