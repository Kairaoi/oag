{{-- Submission Details side panel: DPP review form, AG link, or where the file is. --}}
@php use App\Models\OAG\Crime\AgReview; $stage = $agReview->stage(); $case = $agReview->case; @endphp
                @if ($agReview->canDppAct(auth()->user()))
                    @php $fromAg = $stage === AgReview::STATUS_RETURNED_BY_AG; @endphp
                    <div class="card border-primary mb-3">
                        <div class="card-header bg-primary text-white fw-semibold">DPP Review</div>
                        <div class="card-body">
                            <p class="small text-muted">
                                @if ($fromAg)
                                    The AG returned this file with comments. Send it back to {{ $case->lawyer->name ?? 'the assigned lawyer' }} to work on them.
                                @else
                                    Forward the file to the AG once the brief and charge are final, or return it to {{ $case->lawyer->name ?? 'the assigned lawyer' }} with what to work on.
                                @endif
                            </p>
                            <form method="POST" action="{{ route('crime.ag-reviews.dpp-decision', $agReview->id) }}">
                                @csrf
                                <label for="dpp_comments" class="form-label small fw-semibold">
                                    Comments {{ $fromAg ? '(optional, added to the AG\'s)' : '(required when returning)' }}
                                </label>
                                <textarea name="dpp_comments" id="dpp_comments" rows="4" class="form-control mb-3 @error('dpp_comments') is-invalid @enderror">{{ old('dpp_comments') }}</textarea>
                                @error('dpp_comments')
                                    <div class="invalid-feedback d-block mb-2">{{ $message }}</div>
                                @enderror
                                <div class="d-grid gap-2">
                                    @unless ($fromAg)
                                        <button type="submit" name="action" value="forward" class="btn btn-primary">
                                            <i class="fas fa-share me-1"></i> Forward to AG
                                        </button>
                                    @endunless
                                    <button type="submit" name="action" value="return" class="btn btn-outline-danger">
                                        <i class="fas fa-undo me-1"></i> Return to lawyer
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                @elseif ($agReview->canRecordDecision(auth()->user()))
                    <div class="card border-warning mb-3">
                        <div class="card-header bg-warning fw-semibold">Your decision</div>
                        <div class="card-body">
                            <p class="small text-muted">Approve the file{{ $agReview->isProsecution() ? ' and sign the charge' : '' }}, or return it to the DPP with comments.</p>
                            <a href="{{ route('crime.ag-reviews.edit', $agReview->id) }}" class="btn btn-warning w-100">
                                <i class="fas fa-stamp me-1"></i> Record Decision
                            </a>
                        </div>
                    </div>
                @else
                    <div class="card mb-3">
                        <div class="card-header bg-white fw-semibold">Where it is</div>
                        <div class="card-body">
                            <p class="mb-0">{{ $waitingOn }}</p>
                        </div>
                    </div>
                @endif

                <div class="d-grid gap-2">
                    <a href="{{ route('crime.criminalCase.show', $agReview->case_id) }}" class="btn btn-outline-primary">
                        <i class="fas fa-folder-open me-1"></i> View case
                    </a>
                    <a href="{{ route('crime.ag-reviews.index') }}" class="btn btn-outline-secondary">
                        <i class="fas fa-arrow-left me-1"></i> Back to Submissions
                    </a>
                </div>
