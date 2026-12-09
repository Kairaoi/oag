{{-- The Users, Roles and Permissions lists, kept short enough to need little scrolling. --}}
<style>
    .fi-resource-list-records-page > section { padding-top: 1.25rem; padding-bottom: 1.25rem; row-gap: 1rem; }
    .fi-resource-list-records-page .fi-header-subheading { font-size: .9rem; line-height: 1.4; margin-top: .15rem; max-width: none; }
    .fi-resource-list-records-page .fi-breadcrumbs { display: none; }
    .fi-resource-list-records-page > section > div { row-gap: 1rem; }
    .fi-resource-list-records-page .fi-tabs { margin-inline: 0 auto; padding: .35rem; }
    .fi-resource-list-records-page .fi-ta-text { padding-top: .5rem; padding-bottom: .5rem; row-gap: 0; }
    .fi-resource-list-records-page .fi-ta-header-cell { padding-top: .6rem; padding-bottom: .6rem; }
    /* Users on wide screens: search sits beside the tabs instead of on a row of its own. */
    @media (min-width: 1024px) {
        .fi-resource-users .fi-ta-header-toolbar { position: absolute; right: 0; top: -3.75rem; padding: 0; }
        .fi-resource-users .fi-ta-ctn { position: relative; overflow: visible; }
        .fi-resource-users .fi-ta-header-ctn { border: 0; }
        .fi-resource-users .fi-ta-content { border-top: 0 !important; border-radius: .75rem; }
    }
</style>
