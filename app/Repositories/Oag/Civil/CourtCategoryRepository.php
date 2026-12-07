<?php

namespace App\Repositories\Oag\Civil;

use App\Models\OAG\Civil\CourtCategory; // Adjusted model name
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Collection;
use App\Repositories\CustomBaseRepository;

class CourtCategoryRepository extends CustomBaseRepository // Renamed repository
{
    /**
     * Return the model class name.
     *
     * @return string
     */
    public function model()
    {
        return CourtCategory::class; // Updated model reference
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
     * @return \Illuminate\Database\Eloquent\Model
     */
    public function update(int $id, array $data): Model
    {
        return parent::update($id, $data);
    }

    /**
     * Get data for DataTables.
     *
     * @param string $search
     * @param string $order_by
     * @param string $sort
     * @param bool $trashed
     *
     * @return \Illuminate\Database\Eloquent\Collection
     */
    public function getForDataTable($search = '', $order_by = '', $sort = 'asc', $trashed = false)
    {
        // Court categories, with who created / last updated each (was copied from the civil-case list by mistake).
        $dataTableQuery = $this->getModelInstance()->newQuery()
            ->leftJoin('users as createdBy', 'court_categories.created_by', '=', 'createdBy.id')
            ->leftJoin('users as updatedBy', 'court_categories.updated_by', '=', 'updatedBy.id')
            ->select(
                'court_categories.*',
                'createdBy.name as created_by_name',
                'updatedBy.name as updated_by_name'
            );

        if (!empty($search)) {
            $search = '%' . strtolower($search) . '%';
            $dataTableQuery->where(function ($query) use ($search) {
                $query->whereRaw('LOWER(court_categories.name) LIKE ?', [$search])
                      ->orWhereRaw('LOWER(court_categories.code) LIKE ?', [$search]);
            });
        }

        if ($trashed) {
            $dataTableQuery->onlyTrashed();
        }

        if (!empty($order_by)) {
            $dataTableQuery->orderBy($order_by, $sort);
        }

        return $dataTableQuery->get();
    }


    /**
     * Get a collection of court category names indexed by their IDs.
     *
     * @return \Illuminate\Support\Collection
     */
    public function pluck(): \Illuminate\Support\Collection
    {
        return $this->getModelInstance()->pluck('name', 'id');
    }
}
