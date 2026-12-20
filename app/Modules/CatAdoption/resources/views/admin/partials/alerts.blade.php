@if(session('notice'))
    <div class="alert alert-success" role="status">
        <span>{{ session('notice') }}</span>
        <button type="button" class="alert-close" onclick="this.closest('.alert').remove()" aria-label="Tutup">&times;</button>
    </div>
@endif
@if(session('error'))
    <div class="alert alert-danger" role="alert">
        <span>{{ session('error') }}</span>
        <button type="button" class="alert-close" onclick="this.closest('.alert').remove()" aria-label="Tutup">&times;</button>
    </div>
@endif
