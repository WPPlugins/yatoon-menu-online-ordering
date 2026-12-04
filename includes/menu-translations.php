<?php
/** Merchant-reviewed menu translations using Google Cloud Translation Basic v2. */
defined( 'ABSPATH' ) || exit;

function yatoon_menu_translation_google_targets() {
	return array(
		'en_US'=>'en','en_GB'=>'en','zh_CN'=>'zh-CN','zh_TW'=>'zh-TW','es_MX'=>'es','es_ES'=>'es',
		'fr_FR'=>'fr','de_DE'=>'de','vi_VN'=>'vi','ko_KR'=>'ko','ja_JP'=>'ja','pt_BR'=>'pt','tl'=>'tl','ar'=>'ar',
	);
}

/** Curated restaurant terms for Chinese menus; merchant glossary entries may override these. */
function yatoon_menu_culinary_glossary( $locale ) {
	$terms = array(
		'zh_CN' => array(
			'Hibachi' => '铁板烧',
			'Hibachi Shrimp & Steak Bento Box' => '铁板烧虾和牛排便当',
			'Basil' => '泰式罗勒炒',
			'Coconut Shrimp w. Honey Walnut' => '椰香蜜核桃虾',
			'Mongolian Beef' => '蒙古牛肉',
			"General Tso’s Chicken" => '左宗棠鸡',
			"General Tso's Chicken" => '左宗棠鸡',
			'Manhattan Roll' => '曼哈顿卷',
			'Orange Chicken or Shrimp' => '橙味鸡肉或虾',
			'Pepper Steak with Onion' => '洋葱黑椒牛肉',
			'Broccoli w. Chicken, Beef or Shrimp' => '西兰花配鸡肉、牛肉或虾',
			'Kung Pao' => '宫保风味',
			'Thai Mango' => '泰式芒果',
			'Red Curry' => '红咖喱',
			'Teriyaki Chicken' => '照烧鸡',
			'Sushi Bento Box' => '寿司便当',
			'Pink Lady Roll' => '粉红佳人卷',
			'Dancing Dragon Roll' => '舞龙卷',
			'Sweet Heart Roll' => '甜心卷',
			'Indianapolis Roll' => '印第安纳波利斯卷',
			'Crazy Tuna Roll' => '劲辣金枪鱼卷',
			'Shrimp Tempura Roll' => '虾天妇罗卷',
			'Dynamite Roll' => '劲爆卷',
			'Honey Roll' => '蜜糖卷',
			'Dragon Roll' => '龙卷',
			'Edamame' => '毛豆',
			'Sushi A La Carte' => '单点寿司',
			'Mixed Green Salad' => '田园沙拉',
			'Gyoza (6)' => '日式煎饺（6个）',
			'Spring Roll (2)' => '春卷（2个）',
			'Cheese Wonton (6)' => '芝士云吞（6个）',
			'Soup (Miso / Hot & Sour / Egg Drop)' => '汤品（味噌／酸辣／蛋花）',
			'Bubble Tea / Boba' => '珍珠奶茶',
			'Red Iced Tea' => '冰红茶',
			'Green Tea' => '绿茶',
			'Smoothie' => '冰沙',
			'Soda' => '汽水',
			'Hibachi Fried Rice' => '铁板炒饭',
			'Vegetable Fried Rice' => '蔬菜炒饭',
			'Jalapeño Chicken' => '墨西哥辣椒鸡',
			'Pork Chop with Peking Sauce' => '京酱排骨',
			'California Roll' => '加州卷',
			'Spicy Tuna Roll' => '香辣金枪鱼卷',
			'Salmon Roll' => '三文鱼卷',
			'Tuna Roll' => '金枪鱼卷',
			'Avocado Roll' => '牛油果卷',
			'Cucumber Roll' => '黄瓜卷',
			'Lo Mein' => '捞面',
			'Pad Thai' => '泰式炒河粉',
			'Vegetable Bento Box' => '蔬菜便当',
			'Tofu Bento Box' => '豆腐便当',
		),
		'zh_TW' => array(
			'Hibachi' => '鐵板燒',
			'Hibachi Shrimp & Steak Bento Box' => '鐵板燒蝦和牛排便當',
			'Basil' => '泰式羅勒炒',
			'Coconut Shrimp w. Honey Walnut' => '椰香蜜核桃蝦',
			'Mongolian Beef' => '蒙古牛肉',
			"General Tso’s Chicken" => '左宗棠雞',
			"General Tso's Chicken" => '左宗棠雞',
			'Manhattan Roll' => '曼哈頓卷',
			'Orange Chicken or Shrimp' => '橙香雞肉或蝦',
			'Pepper Steak with Onion' => '洋蔥黑胡椒牛肉',
			'Broccoli w. Chicken, Beef or Shrimp' => '西蘭花配雞肉、牛肉或蝦',
			'Kung Pao' => '宮保風味',
			'Thai Mango' => '泰式芒果',
			'Red Curry' => '紅咖哩',
			'Teriyaki Chicken' => '照燒雞',
			'Sushi Bento Box' => '壽司便當',
			'Pink Lady Roll' => '粉紅佳人卷',
			'Dancing Dragon Roll' => '舞龍卷',
			'Sweet Heart Roll' => '甜心卷',
			'Indianapolis Roll' => '印第安納波利斯卷',
			'Crazy Tuna Roll' => '勁辣鮪魚卷',
			'Shrimp Tempura Roll' => '蝦天婦羅卷',
			'Dynamite Roll' => '勁爆卷',
			'Honey Roll' => '蜜糖卷',
			'Dragon Roll' => '龍卷',
			'Edamame' => '毛豆',
			'Sushi A La Carte' => '單點壽司',
			'Mixed Green Salad' => '田園沙拉',
			'Gyoza (6)' => '日式煎餃（6個）',
			'Spring Roll (2)' => '春卷（2個）',
			'Cheese Wonton (6)' => '芝士雲吞（6個）',
			'Soup (Miso / Hot & Sour / Egg Drop)' => '湯品（味噌／酸辣／蛋花）',
			'Bubble Tea / Boba' => '珍珠奶茶',
			'Red Iced Tea' => '冰紅茶',
			'Green Tea' => '綠茶',
			'Smoothie' => '冰沙',
			'Soda' => '汽水',
			'Hibachi Fried Rice' => '鐵板炒飯',
			'Vegetable Fried Rice' => '蔬菜炒飯',
			'Jalapeño Chicken' => '墨西哥辣椒雞',
			'Pork Chop with Peking Sauce' => '京醬排骨',
			'California Roll' => '加州卷',
			'Spicy Tuna Roll' => '香辣鮪魚卷',
			'Salmon Roll' => '鮭魚卷',
			'Tuna Roll' => '鮪魚卷',
			'Avocado Roll' => '酪梨卷',
			'Cucumber Roll' => '小黃瓜卷',
			'Lo Mein' => '撈麵',
			'Pad Thai' => '泰式炒河粉',
			'Vegetable Bento Box' => '蔬菜便當',
			'Tofu Bento Box' => '豆腐便當',
		),
		'es_ES' => array(
			'Basil' => 'Albahaca tailandesa',
			'Kung Pao' => 'Estilo Kung Pao',
			'Smoothie' => 'Batido de frutas',
		),
		'es_MX' => array(
			'Basil' => 'Albahaca tailandesa',
			'Kung Pao' => 'Estilo Kung Pao',
			'Smoothie' => 'Licuado de frutas',
		),
	);
	return $terms[$locale] ?? array();
}

/** Reviewed descriptions for the bundled Asian restaurant demo menu. */
function yatoon_menu_culinary_descriptions( $locale ) {
	$descriptions = array(
		'zh_CN' => array(
			'Hibachi' => '鸡肉 $12.50；虾或牛排 $13.50。搭配蘑菇、洋葱和西葫芦铁板炒制。套餐另含4块加州卷、1个春卷、1个芝士馄饨，并可选炒饭、白米饭或面条。整份套餐价格相同。',
			'Basil' => '鸡肉 $12.50；牛肉或虾 $13.50。泰式罗勒与西葫芦、蘑菇、竹笋、洋葱和胡萝卜丝一同快炒。套餐另含4块加州卷、1个春卷、1个芝士馄饨，并可选炒饭、白米饭或面条。整份套餐价格相同。',
			'Coconut Shrimp w. Honey Walnut' => '炸虾淋上椰香酱汁，配蜜汁核桃。另含4块加州卷、1个春卷、1个芝士馄饨，并可选炒饭、白米饭或面条。',
			'Mongolian Beef' => '经典蒙古牛肉，搭配洋葱、甜椒和葱。另含4块加州卷、1个春卷、1个芝士馄饨，并可选炒饭、白米饭或面条。',
			'Orange Chicken or Shrimp' => '鸡肉 $12.50；虾 $13.50。鸡肉炸至金黄，配西兰花，可选芝麻酱或橙味酱。另含4块加州卷、1个春卷、1个芝士馄饨，并可选炒饭、白米饭或面条。',
			'Pepper Steak with Onion' => '牛肉配甜椒和洋葱，以棕色酱汁烹制。另含4块加州卷、1个春卷、1个芝士馄饨，并可选炒饭、白米饭或面条。',
			'Broccoli w. Chicken, Beef or Shrimp' => '鸡肉 $12.50；牛肉或虾 $13.50。肉类与西兰花、胡萝卜以清淡棕色酱汁快炒。另含4块加州卷、1个春卷、1个芝士馄饨，并可选炒饭、白米饭或面条。',
			'Kung Pao' => '鸡肉 $12.50；牛肉或虾 $13.50。胡萝卜、青红甜椒与辣椒快炒，撒上花生。另含4块加州卷、1个春卷、1个芝士馄饨，并可选炒饭、白米饭或面条。',
			'Thai Mango' => '鸡肉 $12.50；牛肉或虾 $13.50。搭配鲜芒果、红洋葱、甜椒、芦笋、荷兰豆和西葫芦，以特制芒果酱调味。另含4块加州卷、1个春卷、1个芝士馄饨，并可选炒饭、白米饭或面条。',
			'Red Curry' => '鸡肉 $12.50；牛肉或虾 $13.50。泰式咖喱搭配胡萝卜、西兰花、甜椒、蘑菇、荷兰豆、西葫芦和竹笋。另含4块加州卷、1个春卷、1个芝士馄饨，并可选炒饭、白米饭或面条。',
			'Teriyaki Chicken' => '鸡肉 $12.50；虾或三文鱼 $13.50。另含4块加州卷、1个春卷、1个芝士馄饨，并可选炒饭、白米饭或面条。',
			"General Tso's Chicken" => '人气左宗棠鸡，轻炸后拌入特制甜味酱汁。另含4块加州卷、1个春卷、1个芝士馄饨，并可选炒饭、白米饭或面条。整份套餐价格相同。',
			'Sushi Bento Box' => '4件寿司，$13.50。可选三文鱼、金枪鱼、鳗鱼或黄尾鱼。另配加州卷、春卷、芝士馄饨和沙拉。',
			'Pink Lady Roll' => '金枪鱼、三文鱼、黄尾鱼、牛油果和葱，外层为豆皮海苔并配特制酱汁。单点寿司卷（不含配菜和沙拉）可减 $2.00。',
			'Dancing Dragon Roll' => '虾天妇罗和龙虾，表面配鳗鱼、牛油果、辣味蛋黄酱和鳗鱼酱。单点寿司卷（不含配菜和沙拉）可减 $2.00。',
			'Sweet Heart Roll' => '香脆辣金枪鱼和牛油果，外层包裹金枪鱼，配辣味蛋黄酱。单点寿司卷（不含配菜和沙拉）可减 $2.00。',
			'Indianapolis Roll' => '蟹柳、白身鱼、牛油果、芦笋和奶油奶酪，炸制后配特制酱汁。单点寿司卷（不含配菜和沙拉）可减 $2.00。',
			'Crazy Tuna Roll' => '辣味金枪鱼、脆炸金枪鱼和牛油果，表面配胡椒金枪鱼、飞鱼籽、葱、鳗鱼酱和芥末酱。单点寿司卷（不含配菜和沙拉）可减 $2.00。',
			'Manhattan Roll' => '虾天妇罗和牛油果，表面配辣味金枪鱼、辣味蛋黄酱和鳗鱼酱。单点寿司卷（不含配菜和沙拉）$9.95。',
			'Shrimp Tempura Roll' => '内含虾天妇罗、牛油果和黄瓜，表面配日式蛋黄酱、飞鱼籽和鳗鱼酱。单点寿司卷（不含配菜和沙拉）可减 $2.00。',
			'Dynamite Roll' => '内含三文鱼、芦笋、蟹柳和牛油果，裹上薄浆炸制，配辣味蛋黄酱和鳗鱼酱。单点寿司卷（不含配菜和沙拉）可减 $2.00。',
			'Honey Roll' => '蟹柳、三文鱼、牛油果和奶油奶酪，炸制后配葱、飞鱼籽和特制酱汁。单点寿司卷（不含配菜和沙拉）可减 $2.00。',
			'Dragon Roll' => '鳗鱼和黄瓜卷外包牛油果，表面配飞鱼籽和鳗鱼酱。单点寿司卷（不含配菜和沙拉）可减 $2.00。',
			'Lo Mein' => '鸡肉 $10.50；虾或牛肉 $11.50。柔韧面条与蔬菜一同快炒，并以咸鲜酱汁调味。',
		),
		'zh_TW' => array(
			'Hibachi' => '雞肉 $12.50；蝦或牛排 $13.50。搭配蘑菇、洋蔥和櫛瓜鐵板快炒。套餐另含4塊加州卷、1個春卷、1個起司雲吞，並可選炒飯、白飯或麵條。整份套餐價格相同。',
			'Basil' => '雞肉 $12.50；牛肉或蝦 $13.50。泰式羅勒與櫛瓜、蘑菇、竹筍、洋蔥和紅蘿蔔絲一同快炒。套餐另含4塊加州卷、1個春卷、1個起司雲吞，並可選炒飯、白飯或麵條。整份套餐價格相同。',
			'Coconut Shrimp w. Honey Walnut' => '炸蝦淋上椰香醬汁，搭配蜜汁核桃。另含4塊加州卷、1個春卷、1個起司雲吞，並可選炒飯、白飯或麵條。',
			'Mongolian Beef' => '經典蒙古牛肉，搭配洋蔥、甜椒和青蔥。另含4塊加州卷、1個春卷、1個起司雲吞，並可選炒飯、白飯或麵條。',
			'Orange Chicken or Shrimp' => '雞肉 $12.50；蝦 $13.50。雞肉炸至金黃，搭配花椰菜，可選芝麻醬或橙香醬。另含4塊加州卷、1個春卷、1個起司雲吞，並可選炒飯、白飯或麵條。',
			'Pepper Steak with Onion' => '牛肉搭配甜椒和洋蔥，以棕色醬汁烹調。另含4塊加州卷、1個春卷、1個起司雲吞，並可選炒飯、白飯或麵條。',
			'Broccoli w. Chicken, Beef or Shrimp' => '雞肉 $12.50；牛肉或蝦 $13.50。肉類與花椰菜、紅蘿蔔以清淡棕色醬汁快炒。另含4塊加州卷、1個春卷、1個起司雲吞，並可選炒飯、白飯或麵條。',
			'Kung Pao' => '雞肉 $12.50；牛肉或蝦 $13.50。紅蘿蔔、青紅甜椒與辣椒快炒，撒上花生。另含4塊加州卷、1個春卷、1個起司雲吞，並可選炒飯、白飯或麵條。',
			'Thai Mango' => '雞肉 $12.50；牛肉或蝦 $13.50。搭配鮮芒果、紅洋蔥、甜椒、蘆筍、荷蘭豆和櫛瓜，以特製芒果醬調味。另含4塊加州卷、1個春卷、1個起司雲吞，並可選炒飯、白飯或麵條。',
			'Red Curry' => '雞肉 $12.50；牛肉或蝦 $13.50。泰式咖哩搭配紅蘿蔔、花椰菜、甜椒、蘑菇、荷蘭豆、櫛瓜和竹筍。另含4塊加州卷、1個春卷、1個起司雲吞，並可選炒飯、白飯或麵條。',
			'Teriyaki Chicken' => '雞肉 $12.50；蝦或鮭魚 $13.50。另含4塊加州卷、1個春卷、1個起司雲吞，並可選炒飯、白飯或麵條。',
			"General Tso's Chicken" => '人氣左宗棠雞，輕炸後拌入特製甜味醬汁。另含4塊加州卷、1個春卷、1個起司雲吞，並可選炒飯、白飯或麵條。整份套餐價格相同。',
			'Sushi Bento Box' => '4件壽司，$13.50。可選鮭魚、鮪魚、鰻魚或黃尾魚。另附加州卷、春卷、起司雲吞和沙拉。',
			'Pink Lady Roll' => '鮪魚、鮭魚、黃尾魚、酪梨和青蔥，外層為豆皮海苔並搭配特製醬汁。單點壽司卷（不含配菜和沙拉）可折 $2.00。',
			'Dancing Dragon Roll' => '蝦天婦羅和龍蝦，表面搭配鰻魚、酪梨、辣味美乃滋和鰻魚醬。單點壽司卷（不含配菜和沙拉）可折 $2.00。',
			'Sweet Heart Roll' => '香脆辣鮪魚和酪梨，外層包裹鮪魚，搭配辣味美乃滋。單點壽司卷（不含配菜和沙拉）可折 $2.00。',
			'Indianapolis Roll' => '蟹味棒、白身魚、酪梨、蘆筍和奶油乳酪，炸製後搭配特製醬汁。單點壽司卷（不含配菜和沙拉）可折 $2.00。',
			'Crazy Tuna Roll' => '辣味鮪魚、脆炸鮪魚和酪梨，表面搭配胡椒鮪魚、飛魚卵、青蔥、鰻魚醬和芥末醬。單點壽司卷（不含配菜和沙拉）可折 $2.00。',
			'Manhattan Roll' => '蝦天婦羅和酪梨，表面搭配辣味鮪魚、辣味美乃滋和鰻魚醬。單點壽司卷（不含配菜和沙拉）$9.95。',
			'Shrimp Tempura Roll' => '內含蝦天婦羅、酪梨和小黃瓜，表面搭配日式美乃滋、飛魚卵和鰻魚醬。單點壽司卷（不含配菜和沙拉）可折 $2.00。',
			'Dynamite Roll' => '內含鮭魚、蘆筍、蟹味棒和酪梨，裹上薄漿炸製，搭配辣味美乃滋和鰻魚醬。單點壽司卷（不含配菜和沙拉）可折 $2.00。',
			'Honey Roll' => '蟹味棒、鮭魚、酪梨和奶油乳酪，炸製後搭配青蔥、飛魚卵和特製醬汁。單點壽司卷（不含配菜和沙拉）可折 $2.00。',
			'Dragon Roll' => '鰻魚和小黃瓜卷外包酪梨，表面搭配飛魚卵和鰻魚醬。單點壽司卷（不含配菜和沙拉）可折 $2.00。',
			'Lo Mein' => '雞肉 $10.50；蝦或牛肉 $11.50。柔韌麵條與蔬菜一同快炒，以鹹香醬汁調味。',
		),
	);
	return $descriptions[$locale] ?? array();
}

/** Replace reviewed machine translations at display time while preserving merchant edits. */
function yatoon_menu_curated_translation( $item, $locale, $field, $value ) {
	if ( ! in_array( $field, array( 'name', 'description' ), true ) || ! is_object( $item ) ) { return $value; }
	$entry = $item->translations[$locale] ?? array();
	if ( ! is_array( $entry ) ) { return $value; }
	// Keep matching against the original English dish name even after the
	// localized display name has already been applied to the item object.
	$name = trim( (string) ( $item->source_name ?? $item->name ?? '' ) );
	$terms = $field === 'name' ? yatoon_menu_culinary_glossary( $locale ) : yatoon_menu_culinary_descriptions( $locale );
	if ( ! isset( $terms[$name] ) ) { return $value; }
	$merchant_terms = (array) get_option( 'yatoon_translation_glossary_' . $locale, array() );
	$machine_field = $entry['_field_origin'][$field] ?? ( $entry['_origin'] ?? 'manual' );
	if ( $machine_field === 'machine' ) {
		return $field === 'name' && isset( $merchant_terms[$name] ) && is_string( $merchant_terms[$name] )
			? $merchant_terms[$name]
			: $terms[$name];
	}

	// Legacy translation records store one origin for the entire item. A
	// merchant correction to the name can therefore lock an untouched machine
	// description. Repair only the specific, recognizable bad outputs below;
	// arbitrary merchant-written translations remain untouched.
	if ( $field === 'description' && in_array( $locale, array( 'zh_CN', 'zh_TW' ), true ) ) {
		$bad_terms = $locale === 'zh_CN'
			? array( '仅卷饼', '仅春卷', '甜焗酱' )
			: array( '僅捲餅', '僅卷餅', '僅春卷', '甜焗醬' );
		foreach ( $bad_terms as $bad_term ) {
			if ( is_string( $value ) && strpos( $value, $bad_term ) !== false ) { return $terms[$name]; }
		}
	}
	$known_bad_names = array(
		'es_ES' => array( 'Kung Pao' => array( 'Kung fu' ), 'Smoothie' => array( 'Zalamero' ) ),
		'es_MX' => array( 'Kung Pao' => array( 'Kung fu' ), 'Smoothie' => array( 'Zalamero' ) ),
	);
	foreach ( (array) ( $known_bad_names[$locale][$name] ?? array() ) as $bad_name ) {
		if ( is_string( $value ) && strcasecmp( trim( $value ), $bad_name ) === 0 ) { return $terms[$name]; }
	}
	return $value;
}

function yatoon_menu_sanitize_translations( $posted ) {
	$out = array();
	if ( ! is_array( $posted ) ) { return $out; }
	$allowed = yatoon_menu_translation_google_targets();
	unset( $allowed['en_US'], $allowed['en_GB'] );
	foreach ( $allowed as $locale => $unused ) {
		$raw = isset( $posted[$locale] ) && is_array( $posted[$locale] ) ? $posted[$locale] : array();
		$entry = array(
			'name' => sanitize_text_field( wp_unslash( $raw['name'] ?? '' ) ),
			'description' => sanitize_textarea_field( wp_unslash( $raw['description'] ?? '' ) ),
			'category' => sanitize_text_field( wp_unslash( $raw['category'] ?? '' ) ),
			'modifiers' => array(),
		);
		$raw_modifiers = wp_unslash( $raw['modifiers'] ?? '[]' );
		$mods = is_string($raw_modifiers) ? json_decode($raw_modifiers, true) : null;
		if ( is_array( $mods ) ) {
			foreach ( $mods as $group ) {
				if ( ! is_array( $group ) ) { continue; }
				$clean = array( 'id'=>sanitize_text_field($group['id']??''), 'name' => sanitize_text_field( $group['name'] ?? '' ), 'options' => array() );
				foreach ( (array) ( $group['options'] ?? array() ) as $option ) {
					$clean['options'][] = array( 'id'=>sanitize_text_field(is_array($option)?($option['id']??''):''), 'name' => sanitize_text_field( is_array( $option ) ? ( $option['name'] ?? '' ) : $option ) );
				}
				$entry['modifiers'][] = $clean;
			}
		}
		$previous_id=absint($_GET['item_id']??0); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only item lookup; the save request is nonce-checked by the caller.
		$previous_item=$previous_id?yatoon_get_menu_item($previous_id):null;$previous=$previous_item?($previous_item->translations[$locale]??array()):array();
		$before=array_intersect_key($previous,$entry);
        if(empty($previous)&&empty($entry['name'])&&empty($entry['description'])&&empty($entry['category'])&&empty($entry['modifiers'])){continue;}$entry['_origin']=(yatoon_translation_content_hash($previous)===yatoon_translation_content_hash($entry))?($previous['_origin']??'manual'):'manual';$entry['_source_hash']=$previous['_source_hash']??($previous_item?yatoon_translation_hash($previous_item):'');
		if ( $entry['name'] || $entry['description'] || $entry['category'] || $entry['modifiers'] ) { $out[$locale] = $entry; }
	}
	return $out;
}

function yatoon_menu_render_item_translation_fields( $item ) {
	$translations = is_object( $item ) && isset( $item->translations ) && is_array( $item->translations ) ? $item->translations : array();
	$locales = function_exists('yatoon_translation_locales') ? yatoon_translation_locales() : yatoon_customer_languages();
	unset( $locales['en_US'], $locales['en_GB'] );
	echo '<p class="description">'.esc_html__('Generate translations here or use the background full-menu translation. You can edit any translated dish, description or option before saving.','yatoon-menu-online-ordering').'</p>';
	$bilingual_link = '<a href="'.esc_url(admin_url('admin.php?page=yatoon-menu-experience#yatoon-bilingual-setting')).'">'.esc_html__('Show two menu languages together','yatoon-menu-online-ordering').'</a>';
	/* translators: %s: link to the "Show two menu languages together" setting. */
	echo '<p class="description yatoon-translation-hint">'.wp_kses(sprintf(esc_html__('Translations are shown when a customer picks that language. To show two languages together on the menu, turn on %s.','yatoon-menu-online-ordering'),$bilingual_link),array('a'=>array('href'=>array()))).'</p>';
	$not_added = array();
	foreach ( $locales as $locale => $label ) {
		// Only languages that already hold text for this dish are shown; the rest stay in the form (hidden) until added.
		$added = ! empty( $translations[ $locale ] );
		if ( ! $added ) { $not_added[ $locale ] = $label; }
		$value = $translations[$locale] ?? array();
		if ( is_object( $item ) && ! empty( $value['name'] ) ) { $value['name'] = yatoon_menu_curated_translation( $item, $locale, 'name', $value['name'] ); }
        if(is_object($item)){$value['modifiers']=yatoon_translation_align($item->modifiers,$value['modifiers']??array());}
		echo '<details class="yatoon-translation-locale" data-locale="' . esc_attr( $locale ) . '"' . ( $added ? '' : ' hidden' ) . '><summary>' . esc_html( $label ) . '</summary><div class="yatoon-translation-fields">';
		echo '<label>' . esc_html__('Name','yatoon-menu-online-ordering') . '<input type="text" name="item_translations[' . esc_attr($locale) . '][name]" value="' . esc_attr($value['name'] ?? '') . '"></label>';
		// The dish already belongs to a category, so no extra typing is needed; any saved or generated category translation is kept.
		echo '<input type="hidden" name="item_translations[' . esc_attr($locale) . '][category]" value="' . esc_attr($value['category'] ?? '') . '">';
		echo '<label>'.esc_html__('Description','yatoon-menu-online-ordering').'<textarea rows="2" name="item_translations[' . esc_attr($locale) . '][description]">' . esc_textarea($value['description'] ?? '') . '</textarea></label>';
		if(is_object($item)){foreach((array)$item->modifiers as $gi=>$group){$translated_group=yatoon_translation_group($value['modifiers']??array(),$group,$gi);echo '<label>'.esc_html($group['name']).'<input class="yatoon-translation-option" data-group="'.(int)$gi.'" value="'.esc_attr($translated_group['name']??'').'"></label>';foreach((array)($group['options']??array())as $oi=>$option){echo '<label>'.esc_html($option['name']).'<input class="yatoon-translation-option" data-group="'.(int)$gi.'" data-option="'.(int)$oi.'" value="'.esc_attr(yatoon_translation_option($translated_group['options']??array(),$option,$oi)).'"></label>';}}}
		echo '<input type="hidden" class="yatoon-translated-modifiers" name="item_translations[' . esc_attr($locale) . '][modifiers]" value="' . esc_attr(wp_json_encode($value['modifiers'] ?? array())) . '">';
		echo '<button type="button" class="button yatoon-translate-item" data-locale="' . esc_attr($locale) . '">' . esc_html__( 'Translate menu text', 'yatoon-menu-online-ordering' ) . '</button><span class="yatoon-translation-status" aria-live="polite"></span></div></details>';
	}
	echo '<div class="yatoon-translation-add"' . ( $not_added ? '' : ' hidden' ) . '><label><span class="screen-reader-text">' . esc_html__( 'Add a language', 'yatoon-menu-online-ordering' ) . '</span><select class="yatoon-translation-add-select"><option value="">' . esc_html__( 'Add a language…', 'yatoon-menu-online-ordering' ) . '</option>';
	foreach ( $not_added as $locale => $label ) { echo '<option value="' . esc_attr( $locale ) . '">' . esc_html( $label ) . '</option>'; }
	echo '</select></label> <button type="button" class="button yatoon-translation-add-button">' . esc_html__( 'Add', 'yatoon-menu-online-ordering' ) . '</button> <a class="yatoon-translation-manage" href="' . esc_url( admin_url( 'admin.php?page=yatoon-menu-experience#yatoon-language-settings' ) ) . '">' . esc_html__( 'Manage customer languages', 'yatoon-menu-online-ordering' ) . '</a></div>';
}


function yatoon_menu_bilingual_settings() {
	$languages = function_exists('yatoon_customer_language_catalog') ? yatoon_customer_language_catalog() : array('en_US'=>'English (US)','zh_CN'=>'简体中文');
	$primary = (string) get_option('yatoon_menu_bilingual_primary', 'en_US');
	$secondary = (string) get_option('yatoon_menu_bilingual_secondary', 'zh_CN');
	if (!isset($languages[$primary])) { $primary = 'en_US'; }
	if (!isset($languages[$secondary]) || $secondary === $primary) {
		$secondary = $primary === 'zh_CN' ? 'en_US' : 'zh_CN';
		if (!isset($languages[$secondary])) { $secondary = $primary; }
	}
	return array('enabled'=>(bool)get_option('yatoon_menu_bilingual_display', 0), 'primary'=>$primary, 'secondary'=>$secondary, 'languages'=>$languages);
}

function yatoon_menu_translation_value($item, $locale, $field) {
	$source = array('name'=>$item->name ?? '', 'description'=>$item->description ?? '', 'category'=>$item->category ?? '');
	if (in_array($locale, array('en_US','en_GB'), true)) { return (string)($source[$field] ?? ''); }
	$copy = $item->translations[$locale] ?? array();
	if (!empty($copy[$field])) { return (string) yatoon_menu_curated_translation( $item, $locale, $field, $copy[$field] ); }
	$category_map = (array)get_option('yatoon_category_translations_'.$locale, array());
	if ($field === 'category' && isset($category_map[$source['category']])) { return (string)$category_map[$source['category']]; }
	return (string)($source[$field] ?? '');
}

function yatoon_menu_bilingual_text($primary, $secondary, $class = '') {
	$primary = (string)$primary;
	$secondary = (string)$secondary;
	if ($secondary === '' || $secondary === $primary) { return esc_html($primary); }
	$classes = trim('yatoon-bilingual-text ' . sanitize_html_class($class));
	return '<span class="'.esc_attr($classes).'"><span class="yatoon-bilingual-primary">'.esc_html($primary).'</span><span class="yatoon-bilingual-secondary">'.esc_html($secondary).'</span></span>';
}

function yatoon_menu_localize_items( $items ) {
	$bilingual = yatoon_menu_bilingual_settings();
	$locale = $bilingual['enabled'] ? $bilingual['primary'] : yatoon_customer_effective_language();
	if ( ! $locale || ! is_array( $items ) ) { return $items; }
	foreach ( $items as $item ) {
		if ( ! is_object($item) ) { continue; }
		$item->source_name = (string) $item->name;
		$item->source_category = (string) $item->category;
		$item->source_search = $item->name . ' ' . $item->description . ' ' . $item->category;
		if ($bilingual['enabled']) {
			$secondary = $bilingual['secondary'];
			$item->bilingual_name = yatoon_menu_translation_value($item, $secondary, 'name');
			$item->bilingual_description = yatoon_menu_translation_value($item, $secondary, 'description');
			$item->bilingual_category = yatoon_menu_translation_value($item, $secondary, 'category');
			$item->source_search .= ' '.$item->bilingual_name.' '.$item->bilingual_description.' '.$item->bilingual_category;
		}
		$copy = $item->translations[$locale] ?? array();
		if ( ! is_array($copy) ) { $copy = array(); }
		foreach ( array('name','description','category') as $field ) {
			if ( ! empty($copy[$field]) ) { $item->$field = yatoon_menu_curated_translation( $item, $locale, $field, $copy[$field] ); }
		}
		$category_map=(array)get_option('yatoon_category_translations_'.$locale,array());
		if(isset($category_map[$item->source_category])){$item->category=$category_map[$item->source_category];}
		if ($bilingual['enabled']) {
			if (!$item->bilingual_name || $item->bilingual_name === $item->name) { $item->bilingual_name = ''; }
			if (!$item->bilingual_description || $item->bilingual_description === $item->description) { $item->bilingual_description = ''; }
			if (!$item->bilingual_category || $item->bilingual_category === $item->category) { $item->bilingual_category = ''; }
		}
		if ( ! empty($copy['modifiers']) && is_array($copy['modifiers']) ) {
			foreach ( $item->modifiers as $gi => &$group ) {
				$translated_group = yatoon_translation_group($copy['modifiers'],$group,$gi);
				if ( ! empty($translated_group['name']) ) { $group['display_name'] = $translated_group['name']; }
				if ( isset($group['options']) && is_array($group['options']) ) {
					foreach ( $group['options'] as $oi => &$option ) {
						$translated_option = yatoon_translation_option($translated_group['options']??array(),$option,$oi);
						if ( $translated_option && is_array($option) ) { $option['display_name'] = $translated_option; }
					}
					unset($option);
				}
			}
			unset($group);
		}
	}
	return $items;
}

function yatoon_menu_translate_item_ajax() {
	check_ajax_referer( 'yatoon_admin_nonce', 'nonce' );
	if ( ! current_user_can('manage_options') && ! current_user_can('yatoon_manage_menu') ) { wp_send_json_error(array('message'=>__( 'You are not allowed to translate menu items.', 'yatoon-menu-online-ordering' )), 403); }
	$locale = sanitize_text_field( wp_unslash($_POST['locale'] ?? '') );
	$targets = yatoon_menu_translation_google_targets();
	if ( ! isset($targets[$locale]) || in_array($locale, array('en_US','en_GB'), true) ) { wp_send_json_error(array('message'=>__( 'Unsupported target language.', 'yatoon-menu-online-ordering' )), 400); }
	$key = trim((string) get_option('yatoon_menu_google_translate_api_key', ''));
	if ( '' === $key ) { wp_send_json_error(array('message'=>__( 'Add a Google Cloud Translation API key in Yatoon Menu → Translation first.', 'yatoon-menu-online-ordering' ),'link_text'=>'Yatoon Menu → Translation','link_url'=>admin_url('admin.php?page=yatoon-menu-translation')), 400); }
	$name = sanitize_text_field(wp_unslash($_POST['name'] ?? ''));
	$description = sanitize_textarea_field(wp_unslash($_POST['description'] ?? ''));
	$category = sanitize_text_field(wp_unslash($_POST['category'] ?? ''));
	$raw_modifiers = wp_unslash($_POST['modifiers'] ?? '[]'); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON is decoded and every field is sanitized below.
	$mods = is_string($raw_modifiers) ? json_decode($raw_modifiers, true) : null;
	if ( ! is_array($mods) ) { $mods = array(); }
	$texts = array($name, $description, $category);
	foreach ($mods as $gi=>$group) {
		$texts[] = (string)($group['name'] ?? '');
		foreach ((array)($group['options'] ?? array()) as $oi=>$option) { $texts[] = (string)($option['name'] ?? ''); }
	}
	$translated = array_fill(0, count($texts), '');
	$indexes = array(); foreach ($texts as $i=>$text) { if (trim($text) !== '') { $indexes[] = $i; } }
	if ($indexes) {
		$q = array(); foreach ($indexes as $i) { $q[] = $texts[$i]; }
		$result=yatoon_translation_phrases($q,$locale);
		if(is_wp_error($result)){wp_send_json_error(array('message'=>$result->get_error_message()),502);}
		foreach($indexes as $j=>$i){$translated[$i]=$result[$j];}
	}
	$cursor = 3; $translated_mods = array();
	foreach ($mods as $group) {
		$translated_group = array('id'=>$group['id']??'', 'name'=>$translated[$cursor++], 'options'=>array());
		foreach ((array)($group['options'] ?? array()) as $option) { $translated_group['options'][] = array('id'=>$option['id']??'', 'name'=>$translated[$cursor++]); }
		$translated_mods[] = $translated_group;
	}
	wp_send_json_success(array('name'=>$translated[0],'description'=>$translated[1],'category'=>$translated[2],'modifiers'=>$translated_mods));
}
add_action('wp_ajax_yatoon_translate_menu_item', 'yatoon_menu_translate_item_ajax');


function yatoon_menu_translate_batch_ajax() { yatoon_translation_bulk_start(); }
add_action('wp_ajax_yatoon_translate_menu_batch', 'yatoon_menu_translate_batch_ajax');


function yatoon_menu_test_google_translate_ajax() {
	check_ajax_referer('yatoon_admin_nonce', 'nonce');
	if (!current_user_can('manage_options')) { wp_send_json_error(array('message'=>__( 'Administrator access is required.', 'yatoon-menu-online-ordering' )), 403); }
	$key=isset($_POST['api_key']) ? trim(sanitize_text_field(wp_unslash($_POST['api_key']))) : '';
	if ($key==='') { $key=trim((string)get_option('yatoon_menu_google_translate_api_key','')); }
	if ($key==='') { wp_send_json_error(array('message'=>__( 'Paste an API key first, or save one below.', 'yatoon-menu-online-ordering' )), 400); }
	$response=wp_remote_post('https://translation.googleapis.com/language/translate/v2', array(
		'timeout'=>20,
		'headers'=>array('Accept'=>'application/json','Content-Type'=>'application/json; charset=utf-8','X-Goog-Api-Key'=>$key),
		'body'=>wp_json_encode(array('q'=>array('Yatoon translation test'),'target'=>'zh-CN','format'=>'text')),
	));
	if (is_wp_error($response)) { wp_send_json_error(array('message'=>__( 'WordPress could not reach Google. Check the site server connection.', 'yatoon-menu-online-ordering' )), 502); }
	$code=wp_remote_retrieve_response_code($response); $body=json_decode(wp_remote_retrieve_body($response),true);
	if ($code<200 || $code>=300 || empty($body['data']['translations'][0]['translatedText'])) {
		$message=sanitize_text_field(str_replace($key,'[redacted]',$body['error']['message'] ?? 'Google did not accept the key. Check the API, project, restrictions, and billing.'));
		wp_send_json_error(array('message'=>$message),502);
	}
	$sample=wp_strip_all_tags(html_entity_decode((string)$body['data']['translations'][0]['translatedText'],ENT_QUOTES,'UTF-8'));
	wp_send_json_success(array('message'=>'Connection successful. Test translation: '.$sample));
}
add_action('wp_ajax_yatoon_test_google_translate', 'yatoon_menu_test_google_translate_ajax');

function yatoon_menu_translation_settings_page() { yatoon_translation_dashboard(); }
