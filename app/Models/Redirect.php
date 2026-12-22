<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['old_path', 'new_path', 'status_code'])]
class Redirect extends Model
{
    protected function casts(): array
    {
        return [
            'status_code' => 'integer',
        ];
    }

    public static function record(string $oldPath, string $newPath, int $statusCode = 301): self
    {
        if ($oldPath === $newPath) {
            Redirect::query()->where('old_path', $oldPath)->delete();

            return new Redirect(['old_path' => $oldPath, 'new_path' => $newPath, 'status_code' => $statusCode]);
        }

        Redirect::query()->where('old_path', $newPath)->delete();
        Redirect::query()->where('new_path', $oldPath)->update(['new_path' => $newPath]);

        return Redirect::updateOrCreate(
            ['old_path' => $oldPath],
            ['new_path' => $newPath, 'status_code' => $statusCode],
        );
    }
}
