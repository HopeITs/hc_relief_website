<div>
    <x-table.tools :table="$table" :rows="$rows" :can-export="$canExport" :export-error="$exportError"/>
    <x-table.grid :table="$table" :rows="$rows"/>
</div>
