<?php

namespace App\Repositories\Oag\Crime;

use App\Models\OAG\Crime\Accused;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Collection;
use App\Repositories\CustomBaseRepository;
use Illuminate\Support\Facades\DB;

class AccusedRepository extends CustomBaseRepository
{
    /**
     * Return the model class name.
     *
     * @return string
     */
    public function model()
    {
        return Accused::class;
    }

    /**
     * Count the number of specified model records in the database.
     *
     * @return int
     */
    public function count(): int
    {
        return parent::count();
    }

    /**
     * Create a new model record in the database.
     *
     * @param array $data
     *
     * @return \Illuminate\Database\Eloquent\Model
     */
    public function create(array $data): Model
    {
        return parent::create($data);
    }

    /**
     * Update an existing model record in the database.
     *
     * @param int $id
     * @param array $data
     *
     * @return Model
     */
    public function update(int $id, array $data): Model
    {
        return parent::update($id, $data);
    }

    /**
     * Get data for DataTables with optional search and sorting.
     *
     * @param string $search
     * @param string $order_by
     * @param string $sort
     * @param bool $trashed
     *
     * @return Collection
     */
    public function getForDataTable($search = '', $order_by = '', $sort = 'asc', $trashed = false): Collection
{
    // Offences Charged are recorded per case (case_offence, with a category
    // chosen for that case — see CaseReviewController::buildOffenceSyncData()),
    // not per accused — accused_offence is a leftover from the old
    // per-accused offence design and is never populated any more, which is
    // why these columns always came back blank. Pull them via the accused's
    // case instead, aggregating in case a case has more than one offence.
    $dataTableQuery = $this->getModelInstance()->newQuery()
        ->select([
            'accused.*',
            DB::raw("(SELECT GROUP_CONCAT(DISTINCT offences.offence_name SEPARATOR ', ')
                        FROM case_offence
                        INNER JOIN offences ON offences.id = case_offence.offence_id
                        WHERE case_offence.case_id = accused.case_id) as offence_name"),
            DB::raw("(SELECT GROUP_CONCAT(DISTINCT offence_categories.category_name SEPARATOR ', ')
                        FROM case_offence
                        INNER JOIN offence_categories ON offence_categories.id = case_offence.category_id
                        WHERE case_offence.case_id = accused.case_id) as category_name"),
        ]);

    \App\Support\CrimeAccess::limit($dataTableQuery, 'accused.case_id');

    if (!empty($search)) {
        $search = '%' . strtolower($search) . '%';
        $dataTableQuery->where(function ($query) use ($search) {
            $query->whereRaw('LOWER(accused.accused_particulars) LIKE ?', [$search])
                  ->orWhereRaw('LOWER(accused.gender) LIKE ?', [$search])
                  ->orWhereRaw('LOWER(accused.date_of_birth) LIKE ?', [$search])
                  ->orWhereRaw('LOWER(accused.first_name) LIKE ?', [$search])
                  ->orWhereRaw('LOWER(accused.last_name) LIKE ?', [$search])
                  ->orWhereRaw('EXISTS (SELECT 1 FROM case_offence INNER JOIN offences ON offences.id = case_offence.offence_id
                                    WHERE case_offence.case_id = accused.case_id AND LOWER(offences.offence_name) LIKE ?)', [$search])
                  ->orWhereRaw('EXISTS (SELECT 1 FROM case_offence INNER JOIN offence_categories ON offence_categories.id = case_offence.category_id
                                    WHERE case_offence.case_id = accused.case_id AND LOWER(offence_categories.category_name) LIKE ?)', [$search]);
        });
    }

    if ($trashed) {
        $dataTableQuery->onlyTrashed();
    }

    if (!empty($order_by)) {
        $validOrderBy = ['id', 'case_id',  'first_name', 'last_name', 'accused_particulars', 'gender', 'date_of_birth', 'lawyer_name', 'offence_name', 'category_name'];
        if (in_array($order_by, $validOrderBy)) {
            $dataTableQuery->orderBy($order_by, $sort);
        }
    }

    return $dataTableQuery->get();
}





    public function pluck(): \Illuminate\Support\Collection
    {
        return $this->getModelInstance()->pluck('first_name', 'id');
    }
}
