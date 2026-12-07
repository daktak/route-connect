@if($errors->has('email'))
    <script>
        alert(@js($errors->first('email')));
    </script>
@endif
