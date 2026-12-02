{{--
    Shared "government portal" look for Crime module list/index pages —
    lifted from home.blade.php's Case Management Tools cards, so every list
    page (Criminal Cases, Case Reviews, AG Reviews, Appeal Cases, Court
    Hearings, Victim Management, ...) shares one page-title style and one
    button style instead of each view inventing its own gradient/shadow combo.

    Usage, at the top of a page's @section('content'):
        @include('partials.crime-page-theme')
        <h2 class="page-heading mb-4">Page Title</h2>
        <div class="table-responsive shadow-lg rounded-3 page-card">
            ...table...
        </div>
        <a href="..." class="btn btn-action">Label</a>
--}}
<style>
    .page-heading {
        font-family: Georgia, 'Times New Roman', serif;
        font-weight: 700;
        color: #0a2463;
        letter-spacing: 0.3px;
        border-bottom: 2px solid #dfe3ea;
        padding-bottom: 0.5rem;
    }
    .page-card {
        border: 1px solid #dfe3ea;
        border-top: 3px solid #0a2463;
        border-radius: 4px;
        background: #fff;
    }
    .btn-action {
        border-radius: 3px;
        padding: 0.6rem 1.2rem;
        font-weight: 600;
        letter-spacing: 0.2px;
        background-color: #0a2463;
        border-color: #0a2463;
        color: #fff;
    }
    .btn-action:hover {
        background-color: #08194d;
        border-color: #08194d;
        color: #fff;
    }
</style>
