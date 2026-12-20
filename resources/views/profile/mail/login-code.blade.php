@if($lang === 'ru')
Ваш код для входа в Profile Builder: {{ $code }}

Код действует {{ $minutes }} минут. Никому его не сообщайте.
Если вы не запрашивали код, просто проигнорируйте это письмо.
@elseif($lang === 'en')
Your Profile Builder sign-in code: {{ $code }}

The code is valid for {{ $minutes }} minutes. Do not share it with anyone.
If you did not request it, ignore this email.
@else
Profile Builder kirish kodingiz: {{ $code }}

Kod {{ $minutes }} daqiqa amal qiladi. Uni hech kimga bermang.
Agar siz so'ramagan bo'lsangiz, bu xatni e'tiborsiz qoldiring.
@endif
