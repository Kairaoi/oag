{{-- One attached document: click to open the viewer (with comments), hover for a quick look. --}}
<div class="doc-card"
     data-doc-id="{{ $doc->id }}"
     data-name="{{ $doc->original_name }}"
     data-kind="{{ $doc->previewKind() }}"
     data-preview-url="{{ route('crime.ag-reviews.preview', [$agReview->id, $doc->id]) }}"
     data-download-url="{{ route('crime.ag-reviews.download', [$agReview->id, $doc->id]) }}"
     data-comments-url="{{ route('crime.ag-reviews.document-comments', [$agReview->id, $doc->id]) }}">
    <button type="button" class="doc-open" title="Open {{ $doc->original_name }}">
        <i class="fas {{ $icon }}"></i>
        <span class="text-truncate">{{ $doc->original_name }}</span>
        <span class="doc-comment-count badge rounded-pill {{ $doc->comments_count ? 'bg-primary' : 'd-none' }}"
              title="Comments">
            <i class="fas fa-comment-alt"></i> <span>{{ $doc->comments_count }}</span>
        </span>
    </button>
    <a class="doc-download" href="{{ route('crime.ag-reviews.download', [$agReview->id, $doc->id]) }}" title="Download">
        <i class="fas fa-download"></i>
    </a>
</div>
