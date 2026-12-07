<?php

return [
    /*
     * Days to appeal, counted from the day after the judgment. Used when a
     * court case has no "last day to appeal" of its own. To be confirmed by
     * the AG or DPP against the Court of Appeal Act.
     */
    'appeal_days' => (int) env('CRIME_APPEAL_DAYS', 30),
];
