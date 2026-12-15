#!/bin/sh
set -eu

# shellcheck disable=SC2016
php artisan tinker --execute '
$bucket = (string) config("filesystems.disks.s3.bucket");
try {
    Storage::disk("s3")->getClient()->createBucket(["Bucket" => $bucket]);
    echo "bucket {$bucket} created\n";
} catch (Throwable $exception) {
    echo "bucket {$bucket}: ".class_basename($exception)."\n";
}
'
