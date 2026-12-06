<?php

namespace Soukar\Larepo\Traits;

use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Pagination\LengthAwarePaginator;

trait ApiResponse
{
    /**
     * @param  mixed  $data
     * @param  string|null  $message
     */
    protected function successResponse($data, $message = null)
    {
        $code = func_num_args() >= 3 && func_get_arg(2) !== null
            ? (int) func_get_arg(2)
            : 200;

        $response = [
            'status' => 'Success',
            'message' => $message,
        ];

        if ($data instanceof LengthAwarePaginator || ($data instanceof ResourceCollection && $data->resource instanceof LengthAwarePaginator)) {
            $response['lastPage'] = (int) $data->lastPage();
            $response['currentPage'] = (int) $data->currentPage();
            $response['hasMore'] = (bool) ($data->lastPage() > $data->currentPage());
            $response['total'] = (int) $data->total();
            if (is_array($data->getOptions())) {
                $response['options'] = $data->getOptions();
            }
            $response['data'] = $data->items();
        } else {
            $response['data'] = $data;
        }

        return response()->json($response, $code);
    }

    protected function errorResponse($message, $code, $data = [])
    {
        return response()->json(
            [
                'status' => 'Error',
                'message' => $message,
                'data' => $data,
            ],
            $code
        );
    }

    protected function validationErrorsResponse($validation_errors)
    {
        return response()->json(
            [
                'status' => 'Error',
                'message' => 'validation errors',
                'data' => null,
                'validationErrors' => $validation_errors,
            ],
            422
        );
    }
}
