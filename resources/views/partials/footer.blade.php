<footer class="site-footer py-4 mt-4">
    <div class="container">
        <div class="row gy-4">
            <div class="col-md-4">
                <div class="d-flex align-items-center gap-2 mb-3">
                    <img src="{{ asset('images/oag_logo.png') }}" alt="" style="height: 36px;">
                    <h5 class="mb-0">Office of the Attorney General</h5>
                </div>
                <p class="mb-1">Republic of Kiribati</p>
                <p class="mb-0">Bairiki, Tarawa</p>
            </div>

            <div class="col-md-4">
                <h5>Case Management</h5>
                <p class="mb-1"><a href="{{ route('crime.criminalCase.index') }}">Criminal Case List</a></p>
                <p class="mb-1"><a href="{{ route('crime.CaseReview.index') }}">Case Reviews</a></p>
                <p class="mb-1"><a href="{{ route('crime.court-hearings.index') }}">Court Hearings</a></p>
                <p class="mb-1"><a href="{{ route('crime.ag-reviews.index') }}">DPP &amp; AG Submissions</a></p>
                <p class="mb-1"><a href="{{ route('crime.registry-dispatches.index') }}">Registry Dispatches</a></p>
                <p class="mb-1"><a href="{{ route('crime.police-returns.index') }}">Returned to Police</a></p>
                <p class="mb-0"><a href="{{ route('crime.appeal-notices.index') }}">Appeals by the Accused</a></p>
            </div>

            <div class="col-md-4">
                <h5>Other Divisions</h5>
                <p class="mb-1"><a href="{{ route('civil.boards.index') }}">Civil Case</a></p>
                <p class="mb-1"><a href="{{ route('legal.boards.index') }}">Legal Advice</a></p>
                <p class="mb-0"><a href="{{ route('draft.boards.index') }}">Drafting</a></p>
            </div>
        </div>

        <div class="row mt-4">
            <div class="col text-center footer-bottom pt-3">
                <p class="mb-0">&copy; {{ date('Y') }} Government of Kiribati &middot; Office of the Attorney General. Internal system for authorised personnel only.</p>
            </div>
        </div>
    </div>
</footer>
