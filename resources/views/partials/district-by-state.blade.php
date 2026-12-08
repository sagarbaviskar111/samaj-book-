{{-- Narrows every select[name=district] to the districts of the state chosen in the same form. --}}
<script>
(function () {
    var map = @json(\App\Support\Districts::byState());
    document.querySelectorAll('select[name=district]').forEach(function (district) {
        var state = district.form && district.form.querySelector('[name=state]');
        if (!state) return;
        var all = [].slice.call(district.options);
        function apply() {
            var allowed = map[state.value], keep = district.value;
            district.innerHTML = '';
            all.forEach(function (o) {
                if (!o.value || !allowed || allowed.indexOf(o.value) > -1) district.appendChild(o);
            });
            district.value = keep;
            if (district.selectedIndex < 0) district.value = '';
        }
        state.addEventListener('change', apply);
        state.addEventListener('input', apply);
        apply();
    });
})();
</script>
