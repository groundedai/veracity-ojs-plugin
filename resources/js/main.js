import VeracityCheckPanel from "./VeracityCheckPanel.vue";
import VeracityStatsPage from "./VeracityStatsPage.vue";

pkp.registry.registerComponent("VeracityCheckPanel", VeracityCheckPanel);
pkp.registry.registerComponent("VeracityStatsPage", VeracityStatsPage);

const STAFF_ROLES = [
  pkp.const.ROLE_ID_SITE_ADMIN,
  pkp.const.ROLE_ID_MANAGER,
  pkp.const.ROLE_ID_SUB_EDITOR,
  pkp.const.ROLE_ID_ASSISTANT,
];

// Place the panel between Submission Files and Pre-Review Discussions.
pkp.registry.storeExtend("workflow", (piniaContext) => {
  piniaContext.store.extender.extendFn("getPrimaryItems", (items, args) => {
    const isStaff = pkp.currentUser.roles.some((r) => STAFF_ROLES.includes(r));
    if (!isStaff || !args.submission || args.selectedMenuState?.stageId !== pkp.const.WORKFLOW_STAGE_ID_SUBMISSION) {
      return items;
    }

    const index = items.findIndex((item) => item.props?.namespace === "SUBMISSION_FILES");
    if (index === -1) {
      return items;
    }

    return [
      ...items.slice(0, index + 1),
      {
        component: "VeracityCheckPanel",
        props: { submissionId: args.submission.id, triggerMode: window.veracity.triggerMode },
      },
      ...items.slice(index + 1),
    ];
  });
});
