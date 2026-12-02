<div class="col-md-6 mb-3 {{ $visible ? '' : 'd-none' }}" id="lugarEntregaContainer">
    <label for="lugar_entrega" class="form-label">Lugar de entrega *</label>
    <input type="text" name="lugar_entrega" id="lugar_entrega" maxlength="150"
           class="form-control @error('lugar_entrega') is-invalid @enderror"
           value="{{ old('lugar_entrega', $valorLugar) }}" @disabled(!$visible) @required($visible)>
    @error('lugar_entrega')
        <div class="invalid-feedback">{{ $message }}</div>
    @enderror
</div>
