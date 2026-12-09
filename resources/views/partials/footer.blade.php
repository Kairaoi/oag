<!-- resources/views/partials/footer.blade.php -->
<style>
    .site-footer {
        background: #0a2463;
        color: #c3ccdf;
    }
    .site-footer h5 {
        color: #fff;
        font-size: 13px;
        font-weight: 700;
        letter-spacing: 1px;
        text-transform: uppercase;
        margin-bottom: 0.9rem;
    }
    .site-footer a {
        color: #c3ccdf;
        text-decoration: none;
    }
    .site-footer a:hover {
        color: #7fe3ee;
    }
    .site-footer .footer-bottom {
        border-top: 1px solid rgba(255, 255, 255, 0.12);
        color: #8b98b8;
        font-size: 12.5px;
    }
</style>

<footer class="site-footer py-4">
    <div class="container">
        <div class="row">
            <div class="col text-center">
                <h5>Office of the Attorney General</h5>
                <p class="mb-0">Republic of Kiribati &middot; Bairiki, Tarawa</p>
            </div>
        </div>

        <div class="row mt-4">
            <div class="col text-center footer-bottom pt-3">
                <p class="mb-0">&copy; {{ now('Pacific/Tarawa')->year }} Government of Kiribati &middot; Office of the Attorney General. Internal system for authorised personnel only.</p>
            </div>
        </div>
    </div>
</footer>
