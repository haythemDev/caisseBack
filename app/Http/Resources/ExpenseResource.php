<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ExpenseResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'amount' => $this->amount,
            'description' => $this->description,
            'expense_date' => $this->expense_date->toDateString(),
            'reference' => $this->reference,
            'receipt' => $this->receipt,
            'notes' => $this->notes,
            'category' => new ExpenseCategoryResource($this->whenLoaded('category')),
            'user' => [
                'id' => $this->user->id,
                'name' => $this->user->name,
            ],
            'created_at' => $this->created_at->toISOString(),
        ];
    }
}
