<?php

namespace App\Http\Resources\v1\File;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FileResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'original_name' => $this->when(
                isset($this->resource['original_name']),
                fn () => $this->resource['original_name']
            ),
            'stored_name' => $this->resource['stored_name'],
            'directory' => $this->resource['directory'],
            'path' => $this->resource['path'],
            'extension' => $this->resource['extension'],
            'mime_type' => $this->resource['mime_type'],
            'size' => $this->resource['size'],
            'visibility' => $this->resource['visibility'] ?? null,
            'url' => $this->when(
                isset($this->resource['url']),
                fn () => $this->resource['url']
            ),
            'last_modified' => $this->when(
                isset($this->resource['last_modified']),
                fn () => $this->resource['last_modified']
            ),
        ];
    }
}
