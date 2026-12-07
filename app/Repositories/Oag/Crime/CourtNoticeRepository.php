<?php

namespace App\Repositories\Oag\Crime;

use App\Models\OAG\Crime\CourtNotice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use App\Repositories\CustomBaseRepository;

class CourtNoticeRepository extends CustomBaseRepository
{
    public function model()
    {
        return CourtNotice::class;
    }

    public function create(array $data): Model
    {
        return parent::create($data);
    }

    public function update(int $id, array $data): Model
    {
        $model = $this->getModelInstance()->find($id);

        if (!$model) {
            throw new \Exception("Court notice not found.");
        }

        $model->update($data);
        return $model;
    }

    public function getForDataTable($search = '', $order_by = '', $sort = 'asc', $trashed = false): Collection
    {
        $query = $this->getModelInstance()->newQuery()
            ->join('cases', 'court_notices.case_id', '=', 'cases.id')
            ->join('users as receiver', 'court_notices.received_by', '=', 'receiver.id')
            ->select([
                'court_notices.id',
                'court_notices.case_id',
                'court_notices.notice_type',
                'court_notices.received_at',
                'court_notices.given_to_lawyer_at',
                'cases.case_name',
                'receiver.name as received_by_name',
                'court_notices.deleted_at',
            ]);

        \App\Support\CrimeAccess::limit($query, 'court_notices.case_id');

        if (!empty($search)) {
            $search = '%' . strtolower($search) . '%';
            $query->where(function ($q) use ($search) {
                $q->whereRaw('LOWER(cases.case_name) LIKE ?', [$search])
                    ->orWhereRaw('LOWER(court_notices.notice_type) LIKE ?', [$search])
                    ->orWhereRaw('LOWER(receiver.name) LIKE ?', [$search]);
            });
        }

        if ($trashed) {
            $query->withTrashed();
        }

        if (!empty($order_by)) {
            $query->orderBy($order_by, $sort);
        } else {
            $query->orderBy('court_notices.id', 'desc');
        }

        return $query->get();
    }
}
