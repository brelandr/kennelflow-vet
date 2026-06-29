# Plugin Check Report

**Plugin:** KennelFlow Vet
**Generated at:** 2026-05-12 17:29:55


## `includes/class-kennelflow-vet-emr-soap-notes.php`

| Line | Column | Type | Code | Message | Docs |
| --- | --- | --- | --- | --- | --- |
| 32 | 4 | WARNING | WordPress.DB.PreparedSQL.InterpolatedNotPrepared | Use placeholders and $wpdb-&gt;prepare(); found interpolated variable {$table} at &quot;SELECT * FROM {$table} WHERE pet_post_id = %d ORDER BY created_gmt DESC, id DESC&quot; |  |
| 37 | 17 | WARNING | WordPress.DB.DirectDatabaseQuery.NoCaching | Direct database call without caching detected. Consider using wp_cache_get() / wp_cache_set() or wp_cache_delete(). |  |
| 37 | 18 | WARNING | PluginCheck.Security.DirectDB.UnescapedDBParameter | Unescaped parameter $sql used in $wpdb-&gt;get_results()\n$sql assigned unsafely at line 31. |  |
| 76 | 26 | WARNING | PluginCheck.Security.DirectDB.UnescapedDBParameter | Unescaped parameter $table used in $wpdb-&gt;get_var()\n$table assigned unsafely at line 72. |  |
| 76 | 28 | WARNING | WordPress.DB.DirectDatabaseQuery.DirectQuery | Use of a direct database call is discouraged. |  |
| 76 | 28 | WARNING | WordPress.DB.DirectDatabaseQuery.NoCaching | Direct database call without caching detected. Consider using wp_cache_get() / wp_cache_set() or wp_cache_delete(). |  |
| 79 | 26 | WARNING | PluginCheck.Security.DirectDB.UnescapedDBParameter | Unescaped parameter $table used in $wpdb-&gt;get_var()\n$table assigned unsafely at line 72. |  |
| 81 | 6 | WARNING | WordPress.DB.PreparedSQL.InterpolatedNotPrepared | Use placeholders and $wpdb-&gt;prepare(); found interpolated variable {$table} at &quot;SELECT COUNT(*) FROM \`{$table}\`&quot; |  |
| 89 | 5 | WARNING | WordPress.DB.PreparedSQL.InterpolatedNotPrepared | Use placeholders and $wpdb-&gt;prepare(); found interpolated variable {$table} at &quot;SELECT * FROM {$table} WHERE pet_post_id = %d ORDER BY created_gmt DESC, id DESC LIMIT %d OFFSET %d&quot; |  |
| 97 | 5 | WARNING | WordPress.DB.PreparedSQL.InterpolatedNotPrepared | Use placeholders and $wpdb-&gt;prepare(); found interpolated variable {$table} at &quot;SELECT * FROM {$table} ORDER BY created_gmt DESC, id DESC LIMIT %d OFFSET %d&quot; |  |
| 104 | 17 | WARNING | WordPress.DB.DirectDatabaseQuery.NoCaching | Direct database call without caching detected. Consider using wp_cache_get() / wp_cache_set() or wp_cache_delete(). |  |
| 104 | 18 | WARNING | PluginCheck.Security.DirectDB.UnescapedDBParameter | Unescaped parameter $sql used in $wpdb-&gt;get_results()\n$sql assigned unsafely at line 96. |  |
| 135 | 16 | WARNING | WordPress.DB.DirectDatabaseQuery.NoCaching | Direct database call without caching detected. Consider using wp_cache_get() / wp_cache_set() or wp_cache_delete(). |  |
| 135 | 17 | WARNING | PluginCheck.Security.DirectDB.UnescapedDBParameter | Unescaped parameter $sql used in $wpdb-&gt;get_row()\n$sql assigned unsafely at line 132. |  |
| 189 | 17 | WARNING | PluginCheck.Security.DirectDB.UnescapedDBParameter | Unescaped parameter $table used in $wpdb-&gt;query()\n$table assigned unsafely at line 183. |  |
| 189 | 19 | WARNING | WordPress.DB.DirectDatabaseQuery.NoCaching | Direct database call without caching detected. Consider using wp_cache_get() / wp_cache_set() or wp_cache_delete(). |  |
| 191 | 6 | WARNING | WordPress.DB.PreparedSQL.InterpolatedNotPrepared | Use placeholders and $wpdb-&gt;prepare(); found interpolated variable {$table} at &quot;INSERT INTO {$table} (pet_post_id, encounter_id, author_id, body, parent_id, created_gmt) VALUES (%d, NULL, %d, %s, NULL, %s)&quot; |  |
| 200 | 17 | WARNING | PluginCheck.Security.DirectDB.UnescapedDBParameter | Unescaped parameter $table used in $wpdb-&gt;query()\n$table assigned unsafely at line 183. |  |
| 200 | 19 | WARNING | WordPress.DB.DirectDatabaseQuery.NoCaching | Direct database call without caching detected. Consider using wp_cache_get() / wp_cache_set() or wp_cache_delete(). |  |
| 202 | 6 | WARNING | WordPress.DB.PreparedSQL.InterpolatedNotPrepared | Use placeholders and $wpdb-&gt;prepare(); found interpolated variable {$table} at &quot;INSERT INTO {$table} (pet_post_id, encounter_id, author_id, body, parent_id, created_gmt) VALUES (%d, %d, %d, %s, NULL, %s)&quot; |  |
| 212 | 17 | WARNING | PluginCheck.Security.DirectDB.UnescapedDBParameter | Unescaped parameter $table used in $wpdb-&gt;query()\n$table assigned unsafely at line 183. |  |
| 212 | 19 | WARNING | WordPress.DB.DirectDatabaseQuery.NoCaching | Direct database call without caching detected. Consider using wp_cache_get() / wp_cache_set() or wp_cache_delete(). |  |
| 214 | 6 | WARNING | WordPress.DB.PreparedSQL.InterpolatedNotPrepared | Use placeholders and $wpdb-&gt;prepare(); found interpolated variable {$table} at &quot;INSERT INTO {$table} (pet_post_id, encounter_id, author_id, body, parent_id, created_gmt) VALUES (%d, NULL, %d, %s, %d, %s)&quot; |  |
| 224 | 17 | WARNING | PluginCheck.Security.DirectDB.UnescapedDBParameter | Unescaped parameter $table used in $wpdb-&gt;query()\n$table assigned unsafely at line 183. |  |
| 224 | 19 | WARNING | WordPress.DB.DirectDatabaseQuery.NoCaching | Direct database call without caching detected. Consider using wp_cache_get() / wp_cache_set() or wp_cache_delete(). |  |
| 226 | 6 | WARNING | WordPress.DB.PreparedSQL.InterpolatedNotPrepared | Use placeholders and $wpdb-&gt;prepare(); found interpolated variable {$table} at &quot;INSERT INTO {$table} (pet_post_id, encounter_id, author_id, body, parent_id, created_gmt) VALUES (%d, %d, %d, %s, %d, %s)&quot; |  |

## `includes/class-kennelflow-vet-install.php`

| Line | Column | Type | Code | Message | Docs |
| --- | --- | --- | --- | --- | --- |
| 284 | 10 | WARNING | PluginCheck.Security.DirectDB.UnescapedDBParameter | Unescaped parameter $audit used in $wpdb-&gt;query()\n$audit assigned unsafely at line 272. |  |
| 286 | 5 | WARNING | WordPress.DB.PreparedSQL.InterpolatedNotPrepared | Use placeholders and $wpdb-&gt;prepare(); found interpolated variable {$audit} at &quot;UPDATE \`{$audit}\` a INNER JOIN \`{$soap}\` s ON a.entity_type = %s AND a.entity_id = s.id SET a.pet_post_id = s.pet_post_id WHERE a.pet_post_id = %d&quot; |  |
| 286 | 5 | WARNING | WordPress.DB.PreparedSQL.InterpolatedNotPrepared | Use placeholders and $wpdb-&gt;prepare(); found interpolated variable {$soap} at &quot;UPDATE \`{$audit}\` a INNER JOIN \`{$soap}\` s ON a.entity_type = %s AND a.entity_id = s.id SET a.pet_post_id = s.pet_post_id WHERE a.pet_post_id = %d&quot; |  |
| 292 | 10 | WARNING | PluginCheck.Security.DirectDB.UnescapedDBParameter | Unescaped parameter $audit used in $wpdb-&gt;query()\n$audit assigned unsafely at line 272. |  |
| 294 | 5 | WARNING | WordPress.DB.PreparedSQL.InterpolatedNotPrepared | Use placeholders and $wpdb-&gt;prepare(); found interpolated variable {$audit} at &quot;UPDATE \`{$audit}\` a INNER JOIN \`{$appt}\` ap ON a.entity_type = %s AND a.entity_id = ap.id SET a.pet_post_id = ap.pet_post_id WHERE a.pet_post_id = %d&quot; |  |
| 294 | 5 | WARNING | WordPress.DB.PreparedSQL.InterpolatedNotPrepared | Use placeholders and $wpdb-&gt;prepare(); found interpolated variable {$appt} at &quot;UPDATE \`{$audit}\` a INNER JOIN \`{$appt}\` ap ON a.entity_type = %s AND a.entity_id = ap.id SET a.pet_post_id = ap.pet_post_id WHERE a.pet_post_id = %d&quot; |  |
| 300 | 10 | WARNING | PluginCheck.Security.DirectDB.UnescapedDBParameter | Unescaped parameter $audit used in $wpdb-&gt;query()\n$audit assigned unsafely at line 272. |  |
| 302 | 5 | WARNING | WordPress.DB.PreparedSQL.InterpolatedNotPrepared | Use placeholders and $wpdb-&gt;prepare(); found interpolated variable {$audit} at &quot;UPDATE \`{$audit}\` a INNER JOIN \`{$vac}\` v ON a.entity_type = %s AND a.entity_id = v.id SET a.pet_post_id = v.pet_post_id WHERE a.pet_post_id = %d&quot; |  |
| 302 | 5 | WARNING | WordPress.DB.PreparedSQL.InterpolatedNotPrepared | Use placeholders and $wpdb-&gt;prepare(); found interpolated variable {$vac} at &quot;UPDATE \`{$audit}\` a INNER JOIN \`{$vac}\` v ON a.entity_type = %s AND a.entity_id = v.id SET a.pet_post_id = v.pet_post_id WHERE a.pet_post_id = %d&quot; |  |
| 308 | 10 | WARNING | PluginCheck.Security.DirectDB.UnescapedDBParameter | Unescaped parameter $audit used in $wpdb-&gt;query()\n$audit assigned unsafely at line 272. |  |
| 310 | 5 | WARNING | WordPress.DB.PreparedSQL.InterpolatedNotPrepared | Use placeholders and $wpdb-&gt;prepare(); found interpolated variable {$audit} at &quot;UPDATE \`{$audit}\` a INNER JOIN \`{$enc}\` e ON a.entity_type = %s AND a.entity_id = e.id SET a.pet_post_id = e.pet_post_id WHERE a.pet_post_id = %d&quot; |  |
| 310 | 5 | WARNING | WordPress.DB.PreparedSQL.InterpolatedNotPrepared | Use placeholders and $wpdb-&gt;prepare(); found interpolated variable {$enc} at &quot;UPDATE \`{$audit}\` a INNER JOIN \`{$enc}\` e ON a.entity_type = %s AND a.entity_id = e.id SET a.pet_post_id = e.pet_post_id WHERE a.pet_post_id = %d&quot; |  |
| 316 | 10 | WARNING | PluginCheck.Security.DirectDB.UnescapedDBParameter | Unescaped parameter $audit used in $wpdb-&gt;query()\n$audit assigned unsafely at line 272. |  |
| 318 | 5 | WARNING | WordPress.DB.PreparedSQL.InterpolatedNotPrepared | Use placeholders and $wpdb-&gt;prepare(); found interpolated variable {$audit} at &quot;UPDATE \`{$audit}\` a INNER JOIN \`{$groom}\` g ON a.entity_type = %s AND a.entity_id = g.id SET a.pet_post_id = g.pet_post_id WHERE a.pet_post_id = %d&quot; |  |
| 318 | 5 | WARNING | WordPress.DB.PreparedSQL.InterpolatedNotPrepared | Use placeholders and $wpdb-&gt;prepare(); found interpolated variable {$groom} at &quot;UPDATE \`{$audit}\` a INNER JOIN \`{$groom}\` g ON a.entity_type = %s AND a.entity_id = g.id SET a.pet_post_id = g.pet_post_id WHERE a.pet_post_id = %d&quot; |  |
| 324 | 10 | WARNING | PluginCheck.Security.DirectDB.UnescapedDBParameter | Unescaped parameter $audit used in $wpdb-&gt;query()\n$audit assigned unsafely at line 272. |  |
| 326 | 5 | WARNING | WordPress.DB.PreparedSQL.InterpolatedNotPrepared | Use placeholders and $wpdb-&gt;prepare(); found interpolated variable {$audit} at &quot;UPDATE \`{$audit}\` a INNER JOIN \`{$rx}\` pr ON a.entity_type = %s AND a.entity_id = pr.id SET a.pet_post_id = pr.pet_id WHERE a.pet_post_id = %d&quot; |  |
| 326 | 5 | WARNING | WordPress.DB.PreparedSQL.InterpolatedNotPrepared | Use placeholders and $wpdb-&gt;prepare(); found interpolated variable {$rx} at &quot;UPDATE \`{$audit}\` a INNER JOIN \`{$rx}\` pr ON a.entity_type = %s AND a.entity_id = pr.id SET a.pet_post_id = pr.pet_id WHERE a.pet_post_id = %d&quot; |  |
| 332 | 10 | WARNING | PluginCheck.Security.DirectDB.UnescapedDBParameter | Unescaped parameter $audit used in $wpdb-&gt;query()\n$audit assigned unsafely at line 272. |  |
| 334 | 5 | WARNING | WordPress.DB.PreparedSQL.InterpolatedNotPrepared | Use placeholders and $wpdb-&gt;prepare(); found interpolated variable {$audit} at &quot;UPDATE \`{$audit}\` a INNER JOIN \`{$posts}\` p ON a.entity_type = %s AND a.entity_id = p.ID AND p.post_type = %s INNER JOIN \`{$pmeta}\` pm ON pm.post_id = p.ID AND pm.meta_key = %s SET a.pet_post_id = CAST( pm.meta_value AS UNSIGNED ) WHERE a.pet_post_id = %d&quot; |  |
| 334 | 5 | WARNING | WordPress.DB.PreparedSQL.InterpolatedNotPrepared | Use placeholders and $wpdb-&gt;prepare(); found interpolated variable {$posts} at &quot;UPDATE \`{$audit}\` a INNER JOIN \`{$posts}\` p ON a.entity_type = %s AND a.entity_id = p.ID AND p.post_type = %s INNER JOIN \`{$pmeta}\` pm ON pm.post_id = p.ID AND pm.meta_key = %s SET a.pet_post_id = CAST( pm.meta_value AS UNSIGNED ) WHERE a.pet_post_id = %d&quot; |  |
| 334 | 5 | WARNING | WordPress.DB.PreparedSQL.InterpolatedNotPrepared | Use placeholders and $wpdb-&gt;prepare(); found interpolated variable {$pmeta} at &quot;UPDATE \`{$audit}\` a INNER JOIN \`{$posts}\` p ON a.entity_type = %s AND a.entity_id = p.ID AND p.post_type = %s INNER JOIN \`{$pmeta}\` pm ON pm.post_id = p.ID AND pm.meta_key = %s SET a.pet_post_id = CAST( pm.meta_value AS UNSIGNED ) WHERE a.pet_post_id = %d&quot; |  |
| 342 | 10 | WARNING | PluginCheck.Security.DirectDB.UnescapedDBParameter | Unescaped parameter $audit used in $wpdb-&gt;query()\n$audit assigned unsafely at line 272. |  |
| 344 | 5 | WARNING | WordPress.DB.PreparedSQL.InterpolatedNotPrepared | Use placeholders and $wpdb-&gt;prepare(); found interpolated variable {$audit} at &quot;UPDATE \`{$audit}\` a SET a.pet_post_id = a.entity_id WHERE a.entity_type = %s AND a.pet_post_id = %d&quot; |  |
| 381 | 18 | WARNING | PluginCheck.Security.DirectDB.UnescapedDBParameter | Unescaped parameter $table used in $wpdb-&gt;get_results()\n$table assigned unsafely at line 378. |  |
| 383 | 5 | WARNING | WordPress.DB.PreparedSQL.InterpolatedNotPrepared | Use placeholders and $wpdb-&gt;prepare(); found interpolated variable {$table} at &quot;SHOW COLUMNS FROM \`{$table}\` LIKE %s&quot; |  |
| 394 | 10 | WARNING | PluginCheck.Security.DirectDB.UnescapedDBParameter | Unescaped parameter $table used in $wpdb-&gt;query()\n$table assigned unsafely at line 378. |  |
| 419 | 19 | WARNING | WordPress.DB.DirectDatabaseQuery.DirectQuery | Use of a direct database call is discouraged. |  |
| 419 | 19 | WARNING | WordPress.DB.DirectDatabaseQuery.NoCaching | Direct database call without caching detected. Consider using wp_cache_get() / wp_cache_set() or wp_cache_delete(). |  |
| 431 | 19 | WARNING | WordPress.DB.DirectDatabaseQuery.DirectQuery | Use of a direct database call is discouraged. |  |
| 431 | 19 | WARNING | WordPress.DB.DirectDatabaseQuery.NoCaching | Direct database call without caching detected. Consider using wp_cache_get() / wp_cache_set() or wp_cache_delete(). |  |
| 445 | 20 | WARNING | PluginCheck.Security.DirectDB.UnescapedDBParameter | Unescaped parameter $table used in $wpdb-&gt;query()\n$table assigned unsafely at line 416. |  |

## `includes/class-kennelflow-vet-prescriptions.php`

| Line | Column | Type | Code | Message | Docs |
| --- | --- | --- | --- | --- | --- |
| 104 | 16 | WARNING | WordPress.DB.DirectDatabaseQuery.NoCaching | Direct database call without caching detected. Consider using wp_cache_get() / wp_cache_set() or wp_cache_delete(). |  |
| 104 | 17 | WARNING | PluginCheck.Security.DirectDB.UnescapedDBParameter | Unescaped parameter $table used in $wpdb-&gt;get_row()\n$table assigned unsafely at line 102. |  |
| 138 | 4 | WARNING | WordPress.DB.PreparedSQL.InterpolatedNotPrepared | Use placeholders and $wpdb-&gt;prepare(); found interpolated variable {$table} at &quot;SELECT * FROM {$table} WHERE pet_id IN ({$placeholders}) AND status = %s ORDER BY created_gmt DESC, id DESC&quot; |  |
| 138 | 4 | WARNING | WordPress.DB.PreparedSQL.InterpolatedNotPrepared | Use placeholders and $wpdb-&gt;prepare(); found interpolated variable {$placeholders} at &quot;SELECT * FROM {$table} WHERE pet_id IN ({$placeholders}) AND status = %s ORDER BY created_gmt DESC, id DESC&quot; |  |
| 143 | 17 | WARNING | WordPress.DB.DirectDatabaseQuery.NoCaching | Direct database call without caching detected. Consider using wp_cache_get() / wp_cache_set() or wp_cache_delete(). |  |
| 143 | 18 | WARNING | PluginCheck.Security.DirectDB.UnescapedDBParameter | Unescaped parameter $sql used in $wpdb-&gt;get_results()\n$sql assigned unsafely at line 137. |  |

## `includes/class-kennelflow-vet-emr-grooming.php`

| Line | Column | Type | Code | Message | Docs |
| --- | --- | --- | --- | --- | --- |
| 32 | 4 | WARNING | WordPress.DB.PreparedSQL.InterpolatedNotPrepared | Use placeholders and $wpdb-&gt;prepare(); found interpolated variable {$table} at &quot;SELECT * FROM {$table} WHERE pet_post_id = %d ORDER BY performed_gmt DESC, id DESC&quot; |  |
| 37 | 17 | WARNING | WordPress.DB.DirectDatabaseQuery.NoCaching | Direct database call without caching detected. Consider using wp_cache_get() / wp_cache_set() or wp_cache_delete(). |  |
| 37 | 18 | WARNING | PluginCheck.Security.DirectDB.UnescapedDBParameter | Unescaped parameter $sql used in $wpdb-&gt;get_results()\n$sql assigned unsafely at line 31. |  |

## `includes/class-kennelflow-vet-emr-medical-records.php`

| Line | Column | Type | Code | Message | Docs |
| --- | --- | --- | --- | --- | --- |
| 97 | 4 | WARNING | WordPress.DB.PreparedSQL.InterpolatedNotPrepared | Use placeholders and $wpdb-&gt;prepare(); found interpolated variable {$table} at &quot;SELECT * FROM {$table} WHERE pet_post_id = %d ORDER BY created_gmt DESC LIMIT %d&quot; |  |
| 103 | 17 | WARNING | WordPress.DB.DirectDatabaseQuery.DirectQuery | Use of a direct database call is discouraged. |  |
| 103 | 17 | WARNING | WordPress.DB.DirectDatabaseQuery.NoCaching | Direct database call without caching detected. Consider using wp_cache_get() / wp_cache_set() or wp_cache_delete(). |  |
| 103 | 18 | WARNING | PluginCheck.Security.DirectDB.UnescapedDBParameter | Unescaped parameter $sql used in $wpdb-&gt;get_results()\n$sql assigned unsafely at line 96. |  |

## `includes/class-kennelflow-vet-emr-vaccinations.php`

| Line | Column | Type | Code | Message | Docs |
| --- | --- | --- | --- | --- | --- |
| 32 | 4 | WARNING | WordPress.DB.PreparedSQL.InterpolatedNotPrepared | Use placeholders and $wpdb-&gt;prepare(); found interpolated variable {$table} at &quot;SELECT * FROM {$table} WHERE pet_post_id = %d ORDER BY administered_gmt DESC, id DESC&quot; |  |
| 37 | 17 | WARNING | WordPress.DB.DirectDatabaseQuery.NoCaching | Direct database call without caching detected. Consider using wp_cache_get() / wp_cache_set() or wp_cache_delete(). |  |
| 37 | 18 | WARNING | PluginCheck.Security.DirectDB.UnescapedDBParameter | Unescaped parameter $sql used in $wpdb-&gt;get_results()\n$sql assigned unsafely at line 31. |  |
| 76 | 26 | WARNING | PluginCheck.Security.DirectDB.UnescapedDBParameter | Unescaped parameter $table used in $wpdb-&gt;get_var()\n$table assigned unsafely at line 72. |  |
| 76 | 28 | WARNING | WordPress.DB.DirectDatabaseQuery.DirectQuery | Use of a direct database call is discouraged. |  |
| 76 | 28 | WARNING | WordPress.DB.DirectDatabaseQuery.NoCaching | Direct database call without caching detected. Consider using wp_cache_get() / wp_cache_set() or wp_cache_delete(). |  |
| 79 | 26 | WARNING | PluginCheck.Security.DirectDB.UnescapedDBParameter | Unescaped parameter $table used in $wpdb-&gt;get_var()\n$table assigned unsafely at line 72. |  |
| 81 | 6 | WARNING | WordPress.DB.PreparedSQL.InterpolatedNotPrepared | Use placeholders and $wpdb-&gt;prepare(); found interpolated variable {$table} at &quot;SELECT COUNT(*) FROM \`{$table}\`&quot; |  |
| 89 | 5 | WARNING | WordPress.DB.PreparedSQL.InterpolatedNotPrepared | Use placeholders and $wpdb-&gt;prepare(); found interpolated variable {$table} at &quot;SELECT * FROM {$table} WHERE pet_post_id = %d ORDER BY administered_gmt DESC, id DESC LIMIT %d OFFSET %d&quot; |  |
| 97 | 5 | WARNING | WordPress.DB.PreparedSQL.InterpolatedNotPrepared | Use placeholders and $wpdb-&gt;prepare(); found interpolated variable {$table} at &quot;SELECT * FROM {$table} ORDER BY administered_gmt DESC, id DESC LIMIT %d OFFSET %d&quot; |  |
| 104 | 17 | WARNING | WordPress.DB.DirectDatabaseQuery.NoCaching | Direct database call without caching detected. Consider using wp_cache_get() / wp_cache_set() or wp_cache_delete(). |  |
| 104 | 18 | WARNING | PluginCheck.Security.DirectDB.UnescapedDBParameter | Unescaped parameter $sql used in $wpdb-&gt;get_results()\n$sql assigned unsafely at line 96. |  |
| 135 | 16 | WARNING | WordPress.DB.DirectDatabaseQuery.NoCaching | Direct database call without caching detected. Consider using wp_cache_get() / wp_cache_set() or wp_cache_delete(). |  |
| 135 | 17 | WARNING | PluginCheck.Security.DirectDB.UnescapedDBParameter | Unescaped parameter $sql used in $wpdb-&gt;get_row()\n$sql assigned unsafely at line 132. |  |
| 274 | 15 | WARNING | WordPress.DB.DirectDatabaseQuery.NoCaching | Direct database call without caching detected. Consider using wp_cache_get() / wp_cache_set() or wp_cache_delete(). |  |

## `includes/class-kennelflow-vet-emr-clinical-appointments.php`

| Line | Column | Type | Code | Message | Docs |
| --- | --- | --- | --- | --- | --- |
| 96 | 4 | WARNING | WordPress.DB.PreparedSQL.InterpolatedNotPrepared | Use placeholders and $wpdb-&gt;prepare(); found interpolated variable {$table} at &quot;SELECT * FROM {$table} WHERE pet_post_id = %d ORDER BY start_gmt ASC, id ASC&quot; |  |
| 101 | 17 | WARNING | WordPress.DB.DirectDatabaseQuery.NoCaching | Direct database call without caching detected. Consider using wp_cache_get() / wp_cache_set() or wp_cache_delete(). |  |
| 101 | 18 | WARNING | PluginCheck.Security.DirectDB.UnescapedDBParameter | Unescaped parameter $sql used in $wpdb-&gt;get_results()\n$sql assigned unsafely at line 95. |  |
| 140 | 26 | WARNING | PluginCheck.Security.DirectDB.UnescapedDBParameter | Unescaped parameter $table used in $wpdb-&gt;get_var()\n$table assigned unsafely at line 136. |  |
| 140 | 28 | WARNING | WordPress.DB.DirectDatabaseQuery.DirectQuery | Use of a direct database call is discouraged. |  |
| 140 | 28 | WARNING | WordPress.DB.DirectDatabaseQuery.NoCaching | Direct database call without caching detected. Consider using wp_cache_get() / wp_cache_set() or wp_cache_delete(). |  |
| 143 | 26 | WARNING | PluginCheck.Security.DirectDB.UnescapedDBParameter | Unescaped parameter $table used in $wpdb-&gt;get_var()\n$table assigned unsafely at line 136. |  |
| 145 | 6 | WARNING | WordPress.DB.PreparedSQL.InterpolatedNotPrepared | Use placeholders and $wpdb-&gt;prepare(); found interpolated variable {$table} at &quot;SELECT COUNT(*) FROM \`{$table}\`&quot; |  |
| 153 | 5 | WARNING | WordPress.DB.PreparedSQL.InterpolatedNotPrepared | Use placeholders and $wpdb-&gt;prepare(); found interpolated variable {$table} at &quot;SELECT * FROM {$table} WHERE pet_post_id = %d ORDER BY start_gmt DESC, id DESC LIMIT %d OFFSET %d&quot; |  |
| 161 | 5 | WARNING | WordPress.DB.PreparedSQL.InterpolatedNotPrepared | Use placeholders and $wpdb-&gt;prepare(); found interpolated variable {$table} at &quot;SELECT * FROM {$table} ORDER BY start_gmt DESC, id DESC LIMIT %d OFFSET %d&quot; |  |
| 168 | 17 | WARNING | WordPress.DB.DirectDatabaseQuery.NoCaching | Direct database call without caching detected. Consider using wp_cache_get() / wp_cache_set() or wp_cache_delete(). |  |
| 168 | 18 | WARNING | PluginCheck.Security.DirectDB.UnescapedDBParameter | Unescaped parameter $sql used in $wpdb-&gt;get_results()\n$sql assigned unsafely at line 160. |  |
| 199 | 16 | WARNING | WordPress.DB.DirectDatabaseQuery.NoCaching | Direct database call without caching detected. Consider using wp_cache_get() / wp_cache_set() or wp_cache_delete(). |  |
| 199 | 17 | WARNING | PluginCheck.Security.DirectDB.UnescapedDBParameter | Unescaped parameter $sql used in $wpdb-&gt;get_row()\n$sql assigned unsafely at line 196. |  |
| 232 | 5 | WARNING | WordPress.DB.PreparedSQL.InterpolatedNotPrepared | Use placeholders and $wpdb-&gt;prepare(); found interpolated variable {$table} at &quot;SELECT COUNT(*) FROM {$table} WHERE pet_post_id = %d AND status NOT IN ( &#039;cancelled&#039; ) AND start_gmt &lt; %s AND %s &lt; end_gmt AND id != %d&quot; |  |
| 241 | 5 | WARNING | WordPress.DB.PreparedSQL.InterpolatedNotPrepared | Use placeholders and $wpdb-&gt;prepare(); found interpolated variable {$table} at &quot;SELECT COUNT(*) FROM {$table} WHERE pet_post_id = %d AND status NOT IN ( &#039;cancelled&#039; ) AND start_gmt &lt; %s AND %s &lt; end_gmt&quot; |  |
| 249 | 20 | WARNING | WordPress.DB.DirectDatabaseQuery.NoCaching | Direct database call without caching detected. Consider using wp_cache_get() / wp_cache_set() or wp_cache_delete(). |  |
| 249 | 21 | WARNING | PluginCheck.Security.DirectDB.UnescapedDBParameter | Unescaped parameter $sql used in $wpdb-&gt;get_var()\n$sql assigned unsafely at line 240. |  |
| 451 | 15 | WARNING | WordPress.DB.DirectDatabaseQuery.NoCaching | Direct database call without caching detected. Consider using wp_cache_get() / wp_cache_set() or wp_cache_delete(). |  |
| 493 | 15 | WARNING | WordPress.DB.DirectDatabaseQuery.NoCaching | Direct database call without caching detected. Consider using wp_cache_get() / wp_cache_set() or wp_cache_delete(). |  |

## `includes/class-kennelflow-vet-emr-audit.php`

| Line | Column | Type | Code | Message | Docs |
| --- | --- | --- | --- | --- | --- |
| 165 | 19 | WARNING | PluginCheck.Security.DirectDB.UnescapedDBParameter | Unescaped parameter $t used in $wpdb-&gt;get_row()\n$t assigned unsafely at line 163. |  |
| 165 | 24 | WARNING | WordPress.DB.DirectDatabaseQuery.DirectQuery | Use of a direct database call is discouraged. |  |
| 165 | 24 | WARNING | WordPress.DB.DirectDatabaseQuery.NoCaching | Direct database call without caching detected. Consider using wp_cache_get() / wp_cache_set() or wp_cache_delete(). |  |
| 171 | 19 | WARNING | PluginCheck.Security.DirectDB.UnescapedDBParameter | Unescaped parameter $t used in $wpdb-&gt;get_row()\n$t assigned unsafely at line 169. |  |
| 171 | 24 | WARNING | WordPress.DB.DirectDatabaseQuery.DirectQuery | Use of a direct database call is discouraged. |  |
| 171 | 24 | WARNING | WordPress.DB.DirectDatabaseQuery.NoCaching | Direct database call without caching detected. Consider using wp_cache_get() / wp_cache_set() or wp_cache_delete(). |  |
| 177 | 19 | WARNING | PluginCheck.Security.DirectDB.UnescapedDBParameter | Unescaped parameter $t used in $wpdb-&gt;get_row()\n$t assigned unsafely at line 175. |  |
| 177 | 24 | WARNING | WordPress.DB.DirectDatabaseQuery.DirectQuery | Use of a direct database call is discouraged. |  |
| 177 | 24 | WARNING | WordPress.DB.DirectDatabaseQuery.NoCaching | Direct database call without caching detected. Consider using wp_cache_get() / wp_cache_set() or wp_cache_delete(). |  |
| 183 | 19 | WARNING | PluginCheck.Security.DirectDB.UnescapedDBParameter | Unescaped parameter $t used in $wpdb-&gt;get_row()\n$t assigned unsafely at line 181. |  |
| 183 | 24 | WARNING | WordPress.DB.DirectDatabaseQuery.DirectQuery | Use of a direct database call is discouraged. |  |
| 183 | 24 | WARNING | WordPress.DB.DirectDatabaseQuery.NoCaching | Direct database call without caching detected. Consider using wp_cache_get() / wp_cache_set() or wp_cache_delete(). |  |
| 189 | 19 | WARNING | PluginCheck.Security.DirectDB.UnescapedDBParameter | Unescaped parameter $t used in $wpdb-&gt;get_row()\n$t assigned unsafely at line 187. |  |
| 189 | 24 | WARNING | WordPress.DB.DirectDatabaseQuery.DirectQuery | Use of a direct database call is discouraged. |  |
| 189 | 24 | WARNING | WordPress.DB.DirectDatabaseQuery.NoCaching | Direct database call without caching detected. Consider using wp_cache_get() / wp_cache_set() or wp_cache_delete(). |  |
| 195 | 19 | WARNING | PluginCheck.Security.DirectDB.UnescapedDBParameter | Unescaped parameter $t used in $wpdb-&gt;get_row()\n$t assigned unsafely at line 193. |  |
| 195 | 24 | WARNING | WordPress.DB.DirectDatabaseQuery.DirectQuery | Use of a direct database call is discouraged. |  |
| 195 | 24 | WARNING | WordPress.DB.DirectDatabaseQuery.NoCaching | Direct database call without caching detected. Consider using wp_cache_get() / wp_cache_set() or wp_cache_delete(). |  |
| 397 | 25 | WARNING | PluginCheck.Security.DirectDB.UnescapedDBParameter | Unescaped parameter $sql_count used in $wpdb-&gt;get_var()\n$sql_count assigned unsafely at line 395. |  |
| 405 | 19 | WARNING | PluginCheck.Security.DirectDB.UnescapedDBParameter | Unescaped parameter $sql_items used in $wpdb-&gt;get_results()\n$sql_items assigned unsafely at line 403. |  |
| 430 | 17 | WARNING | WordPress.DB.DirectDatabaseQuery.DirectQuery | Use of a direct database call is discouraged. |  |
| 430 | 17 | WARNING | WordPress.DB.DirectDatabaseQuery.NoCaching | Direct database call without caching detected. Consider using wp_cache_get() / wp_cache_set() or wp_cache_delete(). |  |
| 430 | 18 | WARNING | PluginCheck.Security.DirectDB.UnescapedDBParameter | Unescaped parameter $table used in $wpdb-&gt;get_col()\n$table assigned unsafely at line 427. |  |
| 432 | 5 | WARNING | WordPress.DB.PreparedSQL.InterpolatedNotPrepared | Use placeholders and $wpdb-&gt;prepare(); found interpolated variable {$table} at &quot;SELECT DISTINCT entity_type FROM \`{$table}\` ORDER BY entity_type ASC&quot; |  |

## `includes/class-kennelflow-vet-emr-encounters.php`

| Line | Column | Type | Code | Message | Docs |
| --- | --- | --- | --- | --- | --- |
| 36 | 4 | WARNING | WordPress.DB.PreparedSQL.InterpolatedNotPrepared | Use placeholders and $wpdb-&gt;prepare(); found interpolated variable {$table} at &quot;SELECT * FROM {$table} WHERE pet_post_id = %d ORDER BY encounter_gmt DESC, id DESC&quot; |  |
| 41 | 17 | WARNING | WordPress.DB.DirectDatabaseQuery.NoCaching | Direct database call without caching detected. Consider using wp_cache_get() / wp_cache_set() or wp_cache_delete(). |  |
| 41 | 18 | WARNING | PluginCheck.Security.DirectDB.UnescapedDBParameter | Unescaped parameter $sql used in $wpdb-&gt;get_results()\n$sql assigned unsafely at line 35. |  |
| 69 | 16 | WARNING | WordPress.DB.DirectDatabaseQuery.NoCaching | Direct database call without caching detected. Consider using wp_cache_get() / wp_cache_set() or wp_cache_delete(). |  |
| 69 | 17 | WARNING | PluginCheck.Security.DirectDB.UnescapedDBParameter | Unescaped parameter $sql used in $wpdb-&gt;get_row()\n$sql assigned unsafely at line 66. |  |
| 204 | 14 | WARNING | WordPress.DB.DirectDatabaseQuery.NoCaching | Direct database call without caching detected. Consider using wp_cache_get() / wp_cache_set() or wp_cache_delete(). |  |
| 262 | 14 | WARNING | WordPress.DB.DirectDatabaseQuery.NoCaching | Direct database call without caching detected. Consider using wp_cache_get() / wp_cache_set() or wp_cache_delete(). |  |
| 318 | 14 | WARNING | WordPress.DB.DirectDatabaseQuery.NoCaching | Direct database call without caching detected. Consider using wp_cache_get() / wp_cache_set() or wp_cache_delete(). |  |

## `includes/admin/class-kennelflow-vet-admin-legacy-urls.php`

| Line | Column | Type | Code | Message | Docs |
| --- | --- | --- | --- | --- | --- |
| 44 | 37 | WARNING | WordPress.Security.NonceVerification.Recommended | Processing form data without nonce verification. |  |
| 69 | 34 | WARNING | WordPress.Security.NonceVerification.Recommended | Processing form data without nonce verification. |  |

## `includes/admin/class-kennelflow-vet-admin-emr.php`

| Line | Column | Type | Code | Message | Docs |
| --- | --- | --- | --- | --- | --- |
| 585 | 41 | WARNING | WordPress.Security.ValidatedSanitizedInput.InputNotSanitized | Detected usage of a non-sanitized input variable: $_POST[&#039;kennelflow_vet_encounter_edit_subjective&#039;] |  |
| 588 | 40 | WARNING | WordPress.Security.ValidatedSanitizedInput.InputNotSanitized | Detected usage of a non-sanitized input variable: $_POST[&#039;kennelflow_vet_encounter_edit_objective&#039;] |  |
| 591 | 41 | WARNING | WordPress.Security.ValidatedSanitizedInput.InputNotSanitized | Detected usage of a non-sanitized input variable: $_POST[&#039;kennelflow_vet_encounter_edit_assessment&#039;] |  |
| 594 | 35 | WARNING | WordPress.Security.ValidatedSanitizedInput.InputNotSanitized | Detected usage of a non-sanitized input variable: $_POST[&#039;kennelflow_vet_encounter_edit_plan&#039;] |  |
| 609 | 39 | WARNING | WordPress.Security.ValidatedSanitizedInput.InputNotSanitized | Detected usage of a non-sanitized input variable: $_POST[&#039;kennelflow_vet_encounter_new_subjective&#039;] |  |
| 612 | 38 | WARNING | WordPress.Security.ValidatedSanitizedInput.InputNotSanitized | Detected usage of a non-sanitized input variable: $_POST[&#039;kennelflow_vet_encounter_new_objective&#039;] |  |
| 615 | 39 | WARNING | WordPress.Security.ValidatedSanitizedInput.InputNotSanitized | Detected usage of a non-sanitized input variable: $_POST[&#039;kennelflow_vet_encounter_new_assessment&#039;] |  |
| 618 | 33 | WARNING | WordPress.Security.ValidatedSanitizedInput.InputNotSanitized | Detected usage of a non-sanitized input variable: $_POST[&#039;kennelflow_vet_encounter_new_plan&#039;] |  |
| 643 | 75 | WARNING | WordPress.Security.ValidatedSanitizedInput.InputNotSanitized | Detected usage of a non-sanitized input variable: $_POST[&#039;kennelflow_vet_grooming_notes&#039;] |  |

## `includes/admin/class-kennelflow-vet-audit-log-table.php`

| Line | Column | Type | Code | Message | Docs |
| --- | --- | --- | --- | --- | --- |
| 372 | 21 | WARNING | WordPress.Security.NonceVerification.Recommended | Processing form data without nonce verification. |  |
| 372 | 59 | WARNING | WordPress.Security.NonceVerification.Recommended | Processing form data without nonce verification. |  |

## `includes/class-kennelflow-vet-vaccination-due-reminders.php`

| Line | Column | Type | Code | Message | Docs |
| --- | --- | --- | --- | --- | --- |
| 34 | 4 | WARNING | WordPress.DB.PreparedSQL.InterpolatedNotPrepared | Use placeholders and $wpdb-&gt;prepare(); found interpolated variable {$table} at &quot;SELECT v.*, p.post_title AS pet_title FROM {$table} AS v\n |  |
| 43 | 17 | WARNING | WordPress.DB.DirectDatabaseQuery.NoCaching | Direct database call without caching detected. Consider using wp_cache_get() / wp_cache_set() or wp_cache_delete(). |  |
| 43 | 18 | WARNING | PluginCheck.Security.DirectDB.UnescapedDBParameter | Unescaped parameter $sql used in $wpdb-&gt;get_results()\n$sql assigned unsafely at line 33. |  |

## `includes/class-kennelflow-vet-availability.php`

| Line | Column | Type | Code | Message | Docs |
| --- | --- | --- | --- | --- | --- |
| 197 | 17 | WARNING | PluginCheck.Security.DirectDB.UnescapedDBParameter | Unescaped parameter $query used in $wpdb-&gt;get_col()\n$query assigned unsafely at line 194. |  |
| 319 | 18 | WARNING | WordPress.DB.DirectDatabaseQuery.NoCaching | Direct database call without caching detected. Consider using wp_cache_get() / wp_cache_set() or wp_cache_delete(). |  |
| 319 | 19 | WARNING | PluginCheck.Security.DirectDB.UnescapedDBParameter | Unescaped parameter $query used in $wpdb-&gt;get_var()\n$query assigned unsafely at line 316. |  |

## `includes/class-kennelflow-vet-cron.php`

| Line | Column | Type | Code | Message | Docs |
| --- | --- | --- | --- | --- | --- |
| 101 | 17 | WARNING | WordPress.DB.SlowDBQuery.slow_db_query_meta_query | Detected usage of meta_query, possible slow query. |  |

## `includes/rest/class-kennelflow-vet-rest-me-controller.php`

| Line | Column | Type | Code | Message | Docs |
| --- | --- | --- | --- | --- | --- |
| 88 | 17 | WARNING | WordPress.DB.SlowDBQuery.slow_db_query_meta_query | Detected usage of meta_query, possible slow query. |  |

## `includes/rest/class-kennelflow-vet-rest-pets-controller.php`

| Line | Column | Type | Code | Message | Docs |
| --- | --- | --- | --- | --- | --- |
| 132 | 21 | WARNING | WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in | Using exclusionary parameters, like post__not_in, in calls to get_posts() should be done with caution, see https://wpvip.com/documentation/performance-improvements-by-removing-usage-of-post__not_in/ for more information. |  |

## `includes/class-kennelflow-vet-emr-lab-results.php`

| Line | Column | Type | Code | Message | Docs |
| --- | --- | --- | --- | --- | --- |
| 35 | 17 | WARNING | PluginCheck.Security.DirectDB.UnescapedDBParameter | Unescaped parameter $sql used in $wpdb-&gt;get_row()\n$sql assigned unsafely at line 31. |  |
| 155 | 18 | WARNING | PluginCheck.Security.DirectDB.UnescapedDBParameter | Unescaped parameter $sql used in $wpdb-&gt;get_results()\n$sql assigned unsafely at line 147. |  |

## `includes/class-kennelflow-vet-resource-conflict-manager.php`

| Line | Column | Type | Code | Message | Docs |
| --- | --- | --- | --- | --- | --- |
| 211 | 21 | WARNING | PluginCheck.Security.DirectDB.UnescapedDBParameter | Unescaped parameter $sql used in $wpdb-&gt;get_var()\n$sql assigned unsafely at line 201. |  |
| 255 | 21 | WARNING | PluginCheck.Security.DirectDB.UnescapedDBParameter | Unescaped parameter $sql used in $wpdb-&gt;get_var()\n$sql assigned unsafely at line 245. |  |
