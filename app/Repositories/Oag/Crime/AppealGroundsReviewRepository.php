<?php

namespace App\Repositories\Oag\Crime;

use App\Models\OAG\Crime\AppealGroundsReview;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use App\Repositories\CustomBaseRepository;

class AppealGroundsReviewRepository extends CustomBaseRepository
{
    public function model()
    {
        return AppealGroundsReview::class;
    }

    public function create(array $data): Model
    {
        return parent::create($data);
    }

    public function update(int $id, array $data): Model
    {
        $model = $this->getModelInstance()->find($id);

        if (!$model) {
            throw new \Exception("Appeal grounds review not found.");
        }

        $model->update($data);
        return $model;
    }

    /**
     * The latest grounds-for-appeal submission for a lost court case — a
     * rejected/no-grounds round can't be resubmitted today, but this mirrors
     * AgReviewRepository::getLatestForCase()'s shape for consistency.
     */
    public function getLatestForCourtCase(int $courtCaseId): ?AppealGroundsReview
    {
        return $this->getModelInstance()
            ->where('court_case_id', $courtCaseId)
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Whether this lost court case already has a grounds-for-appeal
     * submission awaiting or having received a decision.
     */
    public function hasSubmission(int $courtCaseId): bool
    {
        return $this->getModelInstance()
            ->where('court_case_id', $courtCaseId)
            ->exists();
    }

    public function getForDataTable($search = '', $order_by = '', $sort = 'asc', $trashed = false): Collection
    {
        $query = $this->getModelInstance()->newQuery()
            ->join('cases', 'appeal_grounds_reviews.case_id', '=', 'cases.id')
            ->join('users as submitter', 'appeal_grounds_reviews.submitted_by', '=', 'submitter.id')
            ->select([
                'appeal_grounds_reviews.id',
                'appeal_grounds_reviews.case_id',
                'appeal_grounds_reviews.court_case_id',
                'appeal_grounds_reviews.ag_decision',
                'appeal_grounds_reviews.decision_date',
                'appeal_grounds_reviews.ag_comments',
                'cases.case_name',
                'submitter.name as submitted_by_name',
                'appeal_grounds_reviews.deleted_at',
            ]);

        if (!empty($search)) {
            $search = '%' . strtolower($search) . '%';
            $query->where(function ($q) use ($search) {
                $q->whereRaw('LOWER(cases.case_name) LIKE ?', [$search])
                    ->orWhereRaw('LOWER(appeal_grounds_reviews.ag_decision) LIKE ?', [$search])
                    ->orWhereRaw('LOWER(submitter.name) LIKE ?', [$search]);
            });
        }

        if ($trashed) {
            $query->withTrashed();
        }

        if (!empty($order_by)) {
            $query->orderBy($order_by, $sort);
        } else {
            $query->orderBy('appeal_grounds_reviews.id', 'desc');
        }

        return $query->get();
    }
}
