#!/usr/bin/env bash
set -euo pipefail
export LC_ALL=C

if [[ $# != 2 || ! $1 =~ ^(seed|query|cleanup)$ || ! $2 =~ ^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$ ]]; then
    echo "Usage: bash rows.sh {seed|query|cleanup} lowercase-uuid" >&2
    exit 2
fi

marker="loki-duplicate-$2"
if prefix=$(magerun2 config:env:show --no-ansi db.table_prefix 2>&1 && printf ':'); then
    prefix=${prefix%$'\n:'}
    prefix=${prefix##*$'\n'}
elif [[ $prefix == *'Unknown key: db.table_prefix'* ]]; then
    prefix=''
else
    echo "$prefix" >&2
    exit 1
fi
[[ $prefix =~ ^[A-Za-z0-9_]*$ ]] || { echo "Invalid table prefix." >&2; exit 1; }
table="\`${prefix}newsletter_template\`"

case $1 in
    seed)
        sql="INSERT INTO $table (template_actual,template_code,template_subject,template_type,
              template_sender_name,template_sender_email) VALUES
              (0,'$marker','Original subject',2,'$marker','fixture@example.com');
              SELECT LAST_INSERT_ID() AS fixture_id"
        header=fixture_id ;;
    query)
        sql="SELECT template_id,template_subject FROM $table
             WHERE template_sender_name='$marker' ORDER BY template_id"
        header=$'template_id\ttemplate_subject' ;;
    cleanup)
        sql="DELETE FROM $table WHERE template_sender_name='$marker'; SELECT ROW_COUNT() AS deleted"
        header=deleted ;;
esac
magerun2 db:query --no-ansi "$sql" |
    awk -v header="$header" -v op="$1" '$0 == header {found=1; next} found {print} END {if (!found && op != "query") exit 1}'
