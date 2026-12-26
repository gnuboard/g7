<?php

/**
 * Ecommerce Module Validation Messages
 *
 * Messages used when FormRequest validation fails
 */
return [
    'exchange_rate_save_failed' => 'Could not save exchange rates.',
    'exchange_rate_provider_unavailable' => 'This exchange rate provider is unavailable.',
    // Product 1:1 Inquiry validation messages
    'inquiries' => [
        'content' => [
            'required' => 'Please enter your inquiry content.',
            'min' => 'Inquiry content must be at least :min characters.',
            'max' => 'Inquiry content may not be greater than :max characters.',
        ],
        'reply_content' => [
            'required' => 'Please enter the reply content.',
            'min' => 'Reply content must be at least 1 character.',
            'max' => 'Reply content may not be greater than 5000 characters.',
        ],
    ],

    // Custom validation messages
    'settings' => [
        'birthday_field_invalid' => 'The birthday field must be one of the date-type member fields.',
        'key_required' => 'The settings key is required.',
        'value_present' => 'The settings value is required.',
        'key_unknown' => 'The settings key cannot be saved: :key',
        'key_server_managed' => 'This setting is recorded by the server and cannot be saved directly.',
        'empty_payload' => 'There are no settings to save. Refresh the page and save again.',
    ],

    // Shipping carrier validation messages
    'shipping_carrier' => [
        'code_required' => 'The carrier code is required.',
        'code_unique' => 'This carrier code is already in use.',
        'code_format' => 'The carrier code may only contain lowercase letters, numbers, and hyphens.',
        'name_required' => 'The carrier name is required.',
        'type_required' => 'The carrier type is required.',
        'type_invalid' => 'The carrier type must be domestic or international.',
    ],

    // List query common validation messages
    'list' => [
        'per_page_max' => 'You can retrieve up to :max items at a time.',
        // Pagination
        'page' => [
            'integer' => 'Page number must be an integer.',
            'min' => 'Page number must be at least 1.',
        ],
        'per_page' => [
            'integer' => 'Items per page must be an integer.',
            'min' => 'Items per page must be at least :min.',
            'max' => 'Items per page cannot exceed :max.',
        ],
        // Sorting
        'sort' => [
            'string' => 'Sort field must be a string.',
            'in' => 'Please select a valid sort option.',
        ],
        'sort_by' => [
            'string' => 'Sort by field must be a string.',
            'in' => 'Please select a valid sort field.',
        ],
        'sort_order' => [
            'string' => 'Sort order must be a string.',
            'in' => 'Sort order must be asc or desc.',
        ],
        // Search
        'search' => [
            'string' => 'Search term must be a string.',
            'max' => 'Search term cannot exceed :max characters.',
        ],
        'search_field' => [
            'string' => 'Search field must be a string.',
            'in' => 'Please select a valid search field.',
        ],
        'search_keyword' => [
            'string' => 'Search keyword must be a string.',
            'max' => 'Search keyword cannot exceed :max characters.',
        ],
        // Product list filters
        'category_id' => [
            'integer' => 'Category ID must be a number.',
        ],
        'no_category' => [
            'boolean' => 'Uncategorized filter must be true or false.',
        ],
        'include_descendants' => [
            'boolean' => 'Include subcategories must be true or false.',
        ],
        'date_type' => [
            'in' => 'Please select a valid date type.',
        ],
        'start_date' => [
            'date' => 'Start date must be a valid date.',
        ],
        'end_date' => [
            'date' => 'End date must be a valid date.',
            'after_or_equal' => 'End date must be on or after the start date.',
        ],
        'sales_status' => [
            'array' => 'Sales status must be an array.',
            'in' => 'Please select a valid sales status.',
        ],
        'display_status' => [
            'in' => 'Please select a valid display status.',
        ],
        'brand_id' => [
            'integer' => 'Brand ID must be a number.',
        ],
        'no_brand' => [
            'boolean' => 'No-brand filter must be true or false.',
        ],
        'label_id' => [
            'integer' => 'The label number must be an integer.',
            'exists' => 'This label does not exist.',
        ],
        'label_ids' => [
            'array' => 'The label condition is not in a valid format.',
            'max' => 'You can select up to :max labels.',
            'integer' => 'The label number must be an integer.',
            'exists' => 'This label does not exist.',
        ],
        'tax_status' => [
            'in' => 'Please select a valid tax status.',
        ],
        'price_type' => [
            'in' => 'Please select a valid price type.',
        ],
        'min_price' => [
            'integer' => 'Minimum price must be a number.',
            'min' => 'Minimum price must be at least 0.',
        ],
        'max_price' => [
            'integer' => 'Maximum price must be a number.',
            'min' => 'Maximum price must be at least 0.',
        ],
        'min_stock' => [
            'integer' => 'Minimum stock must be a number.',
        ],
        'max_stock' => [
            'integer' => 'Maximum stock must be a number.',
        ],
        'shipping_policy_id' => [
            'integer' => 'Shipping policy ID must be a number.',
        ],
        'with_options' => [
            'boolean' => 'Include-options flag must be true or false.',
        ],
        // Filters
        'is_active' => [
            'boolean' => 'Active status must be true or false.',
            'in' => 'Active status value is invalid.',
        ],
        'active_only' => [
            'boolean' => 'Active only filter must be true or false.',
        ],
        'locale' => [
            'string' => 'Locale code must be a string.',
            'in' => 'This language is not supported.',
        ],
        'region' => [
            'string' => 'Region must be a string.',
            'max' => 'Region cannot exceed :max characters.',
        ],
        // Category list
        'parent_id' => [
            'exists' => 'Parent category not found.',
        ],
        'hierarchical' => [
            'boolean' => 'Hierarchical option must be true or false.',
        ],
        'flat' => [
            'boolean' => 'Flat list option must be true or false.',
        ],
        'max_depth' => [
            'integer' => 'Max depth must be an integer.',
            'min' => 'Max depth must be at least :min.',
            'max' => 'Max depth cannot exceed :max.',
        ],
        // Coupon list
        'target_type' => [
            'string' => 'Target type must be a string.',
            'in' => 'Please select a valid target type.',
        ],
        'discount_type' => [
            'string' => 'Discount type must be a string.',
            'in' => 'Please select a valid discount type.',
        ],
        'issue_status' => [
            'string' => 'Issue status must be a string.',
            'in' => 'Please select a valid issue status.',
        ],
        'issue_method' => [
            'string' => 'Issue method must be a string.',
            'in' => 'Please select a valid issue method.',
        ],
        'issue_condition' => [
            'string' => 'Issue condition must be a string.',
            'in' => 'Please select a valid issue condition.',
        ],
        'min_benefit_amount' => [
            'numeric' => 'Minimum benefit amount must be a number.',
            'min' => 'Minimum benefit amount must be at least 0.',
        ],
        'max_benefit_amount' => [
            'numeric' => 'Maximum benefit amount must be a number.',
            'min' => 'Maximum benefit amount must be at least 0.',
        ],
        'min_order_amount' => [
            'numeric' => 'Minimum order amount must be a number.',
            'min' => 'Minimum order amount must be at least 0.',
        ],
        // Date filters
        'created_start_date' => [
            'date' => 'Created start date must be a valid date.',
        ],
        'created_end_date' => [
            'date' => 'Created end date must be a valid date.',
            'after_or_equal' => 'Created end date must be after or equal to start date.',
        ],
        'valid_start_date' => [
            'date' => 'Valid start date must be a valid date.',
        ],
        'valid_end_date' => [
            'date' => 'Valid end date must be a valid date.',
            'after_or_equal' => 'Valid end date must be after or equal to start date.',
        ],
        'issue_start_date' => [
            'date' => 'Issue start date must be a valid date.',
        ],
        'issue_end_date' => [
            'date' => 'Issue end date must be a valid date.',
            'after_or_equal' => 'Issue end date must be after or equal to start date.',
        ],
        // Shipping policy list
        'shipping_methods' => [
            'array' => 'Shipping methods must be an array.',
            'string' => 'Shipping method must be a string.',
            'in' => 'Please select a valid shipping method.',
        ],
        'charge_policies' => [
            'array' => 'Charge policies must be an array.',
            'string' => 'Charge policy must be a string.',
            'in' => 'Please select a valid charge policy.',
        ],
        'countries' => [
            'array' => 'Countries must be an array.',
            'string' => 'Country must be a string.',
            'in' => 'Please select a valid country.',
            'max' => 'Country code may not be greater than :max characters.',
        ],
    ],

    // Product category/option validation messages (root level)
    'category_required' => 'Please select a category.',
    'category_min' => 'Please select at least one category.',
    'category_max' => 'You can select up to 5 categories.',
    'options_required' => 'Please add at least one option.',
    'options_min' => 'Please add at least one option.',
    'selling_price_lte_list' => 'Selling price cannot exceed list price.',
    'option_selling_price_lte_list' => 'Option selling price cannot exceed list price.',
    'claim_reason_code_format' => 'The claim reason code must start with a lowercase letter and may contain lowercase letters, digits, and single underscores as word separators. Codes that are already saved may be left as they are.',

    // Product validation messages
    'product' => [
        'mileage_percent_max' => 'The percentage earn rate cannot exceed 100%.',
        'selling_price_lte_list' => 'The selling price cannot be greater than the list price.',
        'price_min' => 'The price must be greater than 0.',
        // Human-readable field names shown in error messages (StoreProductRequest::attributes())
        'attributes' => [
            'exclude_grade_discount' => 'exclude from grade discount',
            'min_grade_id' => 'minimum purchasable grade',
            'grade_restriction_mode' => 'grade restriction mode',
            'name' => 'product name',
            'product_code' => 'product code',
            'list_price' => 'list price',
            'selling_price' => 'selling price',
            'stock_quantity' => 'stock quantity',
            'safe_stock_quantity' => 'safe stock quantity',
            'option_list_price' => 'option list price',
            'option_selling_price' => 'option selling price',
            'option_price_adjustment' => 'option price adjustment',
            'option_stock_quantity' => 'option stock quantity',
            'option_tax_status' => 'option tax type',
            'option_name' => 'option name',
            'option_code' => 'option code',
            // Multilingual required field names (option groups, additional options, product notice)
            'option_group_name' => 'option group name',
            'additional_option_name' => 'additional option group name',
            'additional_option_value_name' => 'additional option choice name',
            'notice_item_name' => 'product notice item name',
            'notice_item_content' => 'product notice content',
            'short_description' => 'Short Description',
            'manufacturer' => 'Manufacturer',
            'origin' => 'Origin',
            'model_name' => 'Model',
            'is_phone_inquiry' => 'Phone Inquiry Product',
            'seller_email' => 'Seller Email',
            'admin_memo' => 'Store Memo',
        ],
        'name' => [
            'required' => 'Please enter the product name.',
        ],
        'allowed_roles' => [
            'required_when_restricted' => 'Please select at least one allowed role when purchase restriction is enabled.',
        ],
        'name_primary' => [
            'required' => 'Product name in the primary language is required.',
        ],
        'product_code' => [
            'required' => 'Please enter the product code.',
            'unique' => 'This product code is already in use.',
            'regex' => 'The product code may only contain letters, numbers, hyphens (-) and underscores (_).',
        ],
        'list_price' => [
            'required' => 'Please enter the list price.',
            'min' => 'List price must be 0 or greater.',
        ],
        'selling_price' => [
            'required' => 'Please enter the selling price.',
            'min' => 'Selling price must be 0 or greater.',
            'lte' => 'Selling price must be less than or equal to the list price. If changing the default option raised it above the list price, raise the list price too.',
        ],
        'stock_quantity' => [
            'required' => 'Stock quantity is required.',
        ],
        'sales_status' => [
            'required' => 'Sales status is required.',
            'in' => 'Invalid sales status.',
        ],
        'display_status' => [
            'required' => 'Display status is required.',
            'in' => 'Invalid display status.',
        ],
        'tax_status' => [
            'required' => 'Tax status is required.',
            'in' => 'Invalid tax status.',
        ],
        'category_ids' => [
            'required' => 'Please select at least one category.',
            'min' => 'Please select at least one category.',
            'max' => 'You can select up to 5 categories.',
        ],
        'options' => [
            'required' => 'Product options are required.',
            'min' => 'Please add at least one product option.',
            'option_code' => [
                'required_with' => 'Option code is required.',
            ],
            'option_name' => [
                'required_with' => 'Option name is required.',
            ],
            'option_values' => [
                'required_with' => 'Option values are required.',
            ],
            'list_price' => [
                'required_with' => 'Option list price is required.',
            ],
            'selling_price' => [
                'required_with' => 'Option selling price is required.',
            ],
            'stock_quantity' => [
                'required_with' => 'Option stock quantity is required.',
            ],
            'tax_status' => [
                'in' => 'The option tax type must be taxable, tax-free or zero-rated, or left empty.',
            ],
        ],
        'additional_options' => [
            'values' => [
                'required_with' => 'Each additional option group must have at least one choice.',
                'min' => 'Each additional option group must have at least one choice.',
                'max' => 'An additional option group can have up to :max choices.',
                'name' => [
                    'required' => 'Please enter the choice name.',
                ],
                'price_adjustment' => [
                    'min' => 'The additional price must be 0 or greater.',
                ],
            ],
            'name' => [
                'required_with' => 'Please enter the additional option group name.',
            ],
            'max' => 'You can register up to :max additional option groups.',
        ],
        'label_assignments' => [
            'label_id' => [
                'required' => 'Please select a label.',
                'exists' => 'The selected label does not exist.',
            ],
            'end_date' => [
                'after_or_equal' => 'End date must be after or equal to the start date.',
            ],
        ],
        'related_products' => [
            'max' => 'You can pick up to :max related products.',
            'product_id' => [
                'required' => 'Please select a related product.',
                'distinct' => 'The same product cannot be added twice.',
                'exists' => 'The selected product does not exist.',
                'not_self' => 'A product cannot be its own related product.',
            ],
        ],
        'shipping_policy_id' => [
            'exists' => 'The selected shipping policy does not exist.',
        ],
        'common_info_id' => [
            'exists' => 'The selected common info does not exist.',
        ],
        'use_main_image_for_og' => [
            'boolean' => 'The OG image setting must be true or false.',
        ],
        'invalid_sales_status' => 'Invalid sales status.',
        'invalid_display_status' => 'Invalid display status.',
        // Product bulk processing
        'bulk' => [
            'label_ids_required' => 'Please select a label.',
            'label_ids_max' => 'You can select up to :max labels.',
            'label_period_order' => 'The end date must be the same as or after the start date.',
            'ids_required' => 'Please select products to update.',
            'ids_min' => 'Please select at least one product.',
            'product_not_found' => 'Product not found.',
            'option_not_found' => 'Option not found.',
        ],
        'seller_email' => [
            'email' => 'The seller email format is invalid.',
        ],
    ],

    // Option validation messages
    'option' => [
        'bulk' => [
            'ids_required' => 'Please select options to update.',
            'ids_min' => 'Please select at least one option.',
            'invalid_id_format' => 'Invalid option ID format.',
        ],
    ],

    // Bulk processing validation messages
    'bulk' => [
        'ids_required' => 'Please select products to update.',
        'method_required' => 'Please select an update method.',
        'value_required' => 'Please enter a value.',
    ],

    // Option bulk price update validation messages
    'bulk_option_price' => [
        'ids_required' => 'Please select products or options to update.',
        'product_ids' => [
            'required' => 'Please select products to update.',
            'min' => 'Please select at least one product.',
        ],
        'method' => [
            'required' => 'Please select an update method.',
            'in' => 'Please select a valid update method.',
        ],
        'value' => [
            'required' => 'Please enter a value.',
            'integer' => 'The value must be a number.',
            'min' => 'The value must be at least 0.',
        ],
        'unit' => [
            'required' => 'Please select a unit.',
            'in' => 'Please select a valid unit.',
        ],
    ],

    // Option bulk stock update validation messages
    'bulk_option_stock' => [
        'ids_required' => 'Please select products or options to update.',
        'product_ids' => [
            'required' => 'Please select products to update.',
            'min' => 'Please select at least one product.',
        ],
        'method' => [
            'required' => 'Please select an update method.',
            'in' => 'Please select a valid update method.',
        ],
        'value' => [
            'required' => 'Please enter a value.',
            'integer' => 'The value must be a number.',
            'min' => 'The value must be at least 0.',
        ],
    ],

    // Preset validation messages
    'preset' => [
        'name_required' => 'Please enter the preset name.',
        'name_exists' => 'A preset with the same name already exists.',
        'conditions_required' => 'Please enter the search conditions.',
    ],

    // Brand validation messages
    'brand' => [
        'name_required' => 'Please enter the brand name.',
        'slug_required' => 'Please enter the slug.',
        'slug_unique' => 'This slug is already in use.',
        'slug_format' => 'The slug must start with a lowercase letter and contain only lowercase letters, numbers, and hyphens (-).',
        'website_invalid_url' => 'Please enter a valid URL format.',
    ],

    // Product label validation messages
    'label' => [
        'name_required' => 'Please enter the label name.',
        'color_required' => 'Please enter the label color.',
        'color_invalid' => 'The label color must be in #RRGGBB format.',
        'slug_format' => 'The URL name may contain only lowercase letters, numbers and hyphens, and cannot start or end with a hyphen.',
        'slug_taken' => 'This URL name is already in use.',
    ],

    // Category validation messages
    'category' => [
        // 담당 회원은 데이터 범위를 넓히므로 상품 수정 「전체」 범위 관리자만 바꾼다
        'managers_forbidden' => 'Only administrators with the Edit Products permission at the "All" scope can assign category managers.',
        'name_required' => 'Please enter the category name.',
        'slug_required' => 'Please enter the slug.',
        'slug_unique' => 'This slug is already in use.',
        'slug_format' => 'The slug must start with a lowercase letter and contain only lowercase letters, numbers, and hyphens (-).',
        'parent_not_found' => 'Parent category not found.',
        'parent_id' => [
            'self' => 'A category cannot be its own parent.',
            'circular' => 'A descendant category cannot be set as the parent.',
        ],
    ],

    // Product image validation messages
    'product_images' => [
        'file' => [
            'required' => 'Please select an image file.',
            'file' => 'The file is not valid.',
            'image' => 'Only image files can be uploaded.',
            'mimes' => 'Supported image formats: jpeg, png, jpg, gif, webp',
            'max' => 'Image file size must be 10MB or less.',
        ],
        'temp_key' => [
            'string' => 'Temp key must be a string.',
            'max' => 'Temp key must not exceed 64 characters.',
        ],
        'collection' => [
            'in' => 'Please select a valid collection.',
            'enum' => 'Please select a valid collection. (main, detail, additional)',
        ],
        'alt_text' => [
            'array' => 'Alt text must be an array.',
        ],
        'orders' => [
            'required' => 'Please enter the sort order.',
            'array' => 'Sort order must be an array.',
            'min' => 'Please enter at least one sort order.',
            'item' => [
                'required' => 'Please enter a sort order value.',
                'integer' => 'Sort order must be a number.',
                'min' => 'Sort order must be at least 0.',
            ],
        ],
    ],

    // Category image validation messages
    'exhibition' => [
        'discount_starts_required' => 'Enter the discount start date.',
        'discount_ends_required' => 'Enter the discount end date.',
        'slug_format' => 'The address name may contain only lowercase letters, numbers and hyphens, and cannot start or end with a hyphen.',
        'slug_taken' => 'This address name is already in use.',
        'ends_after_starts' => 'The end date must be after the start date.',
        'tabs_max' => 'You can create up to :max tabs.',
        'sections_max' => 'You can create up to :max sections.',
        'type_limit' => 'You can create up to :max :type sections.',
        'product_links_limit' => 'An exhibition can hold up to :max products in total.',
        'products_per_section_max' => 'A product group can hold up to :max products.',
        'coupons_per_section_max' => 'A coupon section can hold up to :max coupons.',
        'coupon_not_download' => 'Only download coupons can be added.',
        'initial_count_range' => 'The initial count must be between 0 and 200 (0 shows all).',
        'tab_key_unknown' => 'The selected tab does not exist.',
        'type_immutable' => 'The type of an existing section cannot be changed. Delete it and create a new one.',
        'duplicate_product' => 'The same product cannot be added twice to one product group.',
        'duplicate_coupon' => 'The same coupon cannot be added twice to one coupon section.',
        'content_too_large' => 'A content section can be up to :maxKB.',
        'style_too_large' => 'Styles in a content section can be up to :maxKB.',
        'image_pc_required' => 'An image section needs a PC image.',
        'link_url_unsafe' => 'The link must be a site path starting with / or an http or https address.',
        'bulk' => [
            'ids_required' => 'Select at least one exhibition.',
            'ids_max' => 'You can select up to :max exhibitions at a time.',
            'ids_exists' => 'Some selected exhibitions no longer exist. Reload the list.',
            'is_visible_required' => 'Choose whether to show or hide.',
        ],
        'attributes' => [
            'category' => 'category',
            'is_visible' => 'visibility',
            'image_temp_key' => 'image temp key',
            'tabs' => 'tabs',
            'tab_key' => 'tab key',
            'sections' => 'sections',
            'section_key' => 'section key',
            'section_position' => 'section position',
            'section_type' => 'section type',
            'section_content' => 'content',
            'initial_count' => 'initial count',
            'section_products' => 'group products',
            'section_coupons' => 'coupons',
            'link_new_window' => 'open in new window',
            'status' => 'status',
            'search' => 'search keyword',
            'sort_by' => 'sort by',
            'sort_order' => 'sort order',
            'per_page' => 'items per page',
            'page' => 'page',
            'offset' => 'offset',
            'limit' => 'limit',
            'tab' => 'tab',
            'locale' => 'language',
            'style_version' => 'style version',
            'category_order' => 'category order',
            'image_file' => 'image file',
            'image_slot' => 'image slot',
            'exhibition' => 'exhibition',
            'slug' => 'address name',
            'title' => 'title',
            'subtitle' => 'subtitle',
            'starts_at' => 'start date',
            'ends_at' => 'end date',
            'after_end' => 'after end',
            'tab_name' => 'tab name',
            'section_title' => 'group title',
            'link_url' => 'link address',
            'discount_rates' => 'discount table by grade',
            'discount_grade' => 'discount grade',
            'discount_type' => 'discount type',
            'discount_rate' => 'discount rate',
            'discount_amount' => 'discount amount',
            'max_discount_amount' => 'maximum discount',
            'category_name' => 'category name',
            'ids' => 'selected exhibitions',
            'search_field' => 'search field',
            'date_type' => 'date basis',
            'start_date' => 'period start date',
            'end_date' => 'period end date',
        ],
    ],
    'category_product_order' => [
        'product_ids' => [
            'required' => 'Please send the product order list.',
            'max' => 'You can order up to :max products per category.',
            'distinct' => 'The same product cannot be added twice.',
            'exists' => 'The selected product does not exist.',
            'in_scope' => 'Only products in this category (including subcategories) can be ordered.',
        ],
        'attributes' => [
            'product_ids' => 'product order',
        ],
    ],
    'category_images' => [
        'file' => [
            'required' => 'Please select an image file.',
            'file' => 'The file is not valid.',
            'image' => 'Only image files are allowed.',
            'mimes' => 'Supported image formats: jpeg, png, jpg, gif, webp',
            'max' => 'Image file size must be 10MB or less.',
        ],
        'temp_key' => [
            'string' => 'Temp key must be a string.',
            'max' => 'Temp key cannot exceed 64 characters.',
        ],
        'collection' => [
            'in' => 'Please select a valid collection.',
        ],
        'alt_text' => [
            'array' => 'Alt text must be an array.',
        ],
        'orders' => [
            'required' => 'Please enter the sort order.',
            'array' => 'Sort order must be an array.',
            'min' => 'Please enter at least one sort order.',
            'item' => [
                'required' => 'Please enter a sort order value.',
                'integer' => 'Sort order must be a number.',
                'min' => 'Sort order must be at least 0.',
            ],
        ],
    ],

    // Product Notice Template validation messages
    'product_notice_template' => [
        'name_required' => 'Please enter the product category name.',
        'name_max' => 'Product category name cannot exceed 100 characters.',
        'fields_required' => 'Please add at least one field.',
        'fields_min' => 'Please add at least one field.',
        'field_name_required' => 'Please enter the field name.',
        'field_name_min' => 'Please enter the field name.',
        'field_name_max' => 'Field name cannot exceed 200 characters.',
        'field_content_required' => 'Please enter the content.',
        'field_content_min' => 'Please enter the content.',
        'field_content_max' => 'Content cannot exceed 2000 characters.',
    ],

    // Coupon validation messages
    'coupon' => [
        'auto_apply_forbidden' => 'You do not have permission to create or change auto-apply coupons.',
        'periodic_cycle_required' => 'Choose a periodic cycle (day of month, weekday, or first day of quarter).',
        'auto_condition_invalid' => 'Automatic issuing requires signup, first purchase or birthday as the condition.',
        'manual_condition_required' => 'Direct and download coupons must use the manual condition.',
        'first_purchase_trigger_required' => 'Choose when the first purchase coupon is issued.',
        'name' => [
            'required' => 'Please enter the coupon name.',
        ],
        'name_ko' => [
            'required' => 'Please enter the Korean coupon name.',
        ],
        'coupon_code' => [
            'required' => 'Please enter the coupon code.',
            'unique' => 'This coupon code is already in use.',
        ],
        'target_type' => [
            'required' => 'Please select a target type.',
            'in' => 'Please select a valid target type.',
        ],
        'discount_type' => [
            'required' => 'Please select a discount type.',
            'in' => 'Please select a valid discount type.',
        ],
        'discount_value' => [
            'required' => 'Please enter a discount value.',
            'numeric' => 'Discount value must be a number.',
            'min' => 'Discount value must be at least 0.',
        ],
        'max_discount_amount' => [
            'numeric' => 'Maximum discount amount must be a number.',
            'min' => 'Maximum discount amount must be at least 0.',
        ],
        'min_order_amount' => [
            'numeric' => 'Minimum order amount must be a number.',
            'min' => 'Minimum order amount must be at least 0.',
        ],
        'max_issue_count' => [
            'integer' => 'Maximum issue count must be an integer.',
            'min' => 'Maximum issue count must be at least 0.',
        ],
        'max_use_count_per_user' => [
            'integer' => 'Maximum use count per user must be an integer.',
            'min' => 'Maximum use count per user must be at least 0.',
        ],
        'valid_from' => [
            'date' => 'Valid from must be a date.',
        ],
        'valid_until' => [
            'date' => 'Valid until must be a date.',
            'after_or_equal' => 'Valid until must be after or equal to valid from.',
        ],
        'issue_start_at' => [
            'date' => 'Issue start date must be a date.',
        ],
        'issue_end_at' => [
            'date' => 'Issue end date must be a date.',
            'after_or_equal' => 'Issue end date must be after or equal to issue start date.',
        ],
        'issue_status' => [
            'required' => 'Please select an issue status.',
            'in' => 'Please select a valid issue status.',
        ],
        'issue_method' => [
            'in' => 'Please select a valid issue method.',
        ],
        'issue_condition' => [
            'in' => 'Please select a valid issue condition.',
        ],
        'combinable' => [
            'boolean' => 'Combinable must be true or false.',
        ],
        'products' => [
            'array' => 'Products must be an array.',
        ],
        'categories' => [
            'array' => 'Categories must be an array.',
        ],
        'ids' => [
            'required' => 'Please select coupons to update.',
            'array' => 'Coupon IDs must be an array.',
            'min' => 'Please select at least one coupon.',
        ],
        // Flat format keys (unified with FormRequest)
        'name_required' => 'Please enter the coupon name.',
        'target_type_required' => 'Please select a target type.',
        'discount_type_required' => 'Please select a discount type.',
        'discount_value_required' => 'Please enter a discount value.',
        'discount_value_rate_min' => 'Discount rate must be at least 1%.',
        'discount_value_rate_max' => 'Discount rate must not exceed 100%.',
        'discount_value_fixed_min' => 'Discount amount must be at least 1.',
        'issue_method_required' => 'Please select an issue method.',
        'issue_condition_required' => 'Please select an issue condition.',
        'valid_type_required' => 'Please select a validity type.',
        'valid_days_required' => 'Please enter the number of valid days.',
        'valid_from_required' => 'Please enter the valid from date.',
        'valid_to_required' => 'Please enter the valid until date.',
        'valid_to_after_from' => 'Valid until date must be after or equal to valid from date.',
        'ids_required' => 'Please select coupons to update.',
        'ids_min' => 'Please select at least one coupon.',
        'issue_status_required' => 'Please select an issue status.',
        'issue_status_invalid' => 'Please select a valid issue status.',
        'id_required' => 'Coupon ID is required.',
        'id_integer' => 'Coupon ID must be an integer.',
        'id_not_found' => 'Coupon not found.',
        'target_scope_all_only' => 'Order amount and shipping fee coupons apply to the whole order, so products or categories cannot be selected.',
        'target_products_required' => 'Select at least one target product.',
        'target_categories_required' => 'Select at least one target category.',
        'user_ids_required' => 'Please select members to issue the coupon to.',
        'user_ids_min' => 'Please select at least one member.',
        'user_ids_invalid' => 'One or more selected members do not exist.',
        'user_withdrawn' => 'Coupons cannot be issued to a withdrawn member.',
    ],

    // Order validation messages (orders.* format - unified with FormRequest)
    'orders' => [
        'ids' => [
            'required' => 'Please select orders to update.',
            'array' => 'Order IDs must be an array.',
            'min' => 'Please select at least one order.',
            'exists' => 'Order not found.',
        ],
        'order_status' => [
            'required' => 'Please select an order status.',
            'array' => 'Order status must be an array.',
            'string' => 'Order status must be a string.',
            'in' => 'Please select a valid order status.',
        ],
        'carrier_id' => [
            'required' => 'Please select a carrier.',
            'exists' => 'The selected carrier does not exist.',
        ],
        'tracking_number' => [
            'required' => 'Please enter a tracking number.',
            'string' => 'Tracking number must be a string.',
            'max' => 'Tracking number cannot exceed 50 characters.',
            'requires_status' => 'Please also change the shipping status when entering a tracking number.',
        ],
        'admin_memo' => [
            'max' => 'Admin memo must not exceed 2000 characters.',
        ],
        'recipient_name' => [
            'required' => 'Please enter the recipient name.',
            'max' => 'Recipient name must not exceed 50 characters.',
        ],
        'recipient_phone' => [
            'required_without' => 'Either phone or tel number is required.',
            'max' => 'Recipient phone must not exceed 20 characters.',
        ],
        'recipient_tel' => [
            'required_without' => 'Either tel or phone number is required.',
            'max' => 'Recipient tel must not exceed 20 characters.',
        ],
        'recipient_zipcode' => [
            'required' => 'Please enter the zipcode.',
            'max' => 'Zipcode must not exceed 10 characters.',
        ],
        'recipient_address' => [
            'required' => 'Please enter an address. Use the zipcode search.',
            'max' => 'Address must not exceed 255 characters.',
        ],
        'recipient_detail_address' => [
            'required' => 'Please enter a detail address.',
            'max' => 'Detail address must not exceed 255 characters.',
        ],
        'delivery_memo' => [
            'max' => 'Delivery memo must not exceed 500 characters.',
        ],
        'recipient_country_code' => [
            'size' => 'Country code must be exactly 2 characters.',
        ],
        'email' => [
            'required' => 'Please enter an email address.',
            'email' => 'Please enter a valid email address.',
            'max' => 'Email address must not exceed 255 characters.',
        ],
        'email_message' => [
            'required' => 'Please enter an email message.',
            'max' => 'Email message must not exceed 5000 characters.',
        ],
        'not_found' => 'Order not found.',
        'cannot_update' => 'This order cannot be updated.',
        'cannot_cancel' => 'This order cannot be cancelled.',
        'cannot_refund' => 'This order cannot be refunded.',
        'carrier_required' => 'A carrier is required for the selected status.',
        'tracking_number_required' => 'A tracking number is required for the selected status.',
        // Status transition rules (block reverse / non-sequential transitions)
        'status_transition' => [
            'invalid' => 'Cannot change status from :from to :to.',
            'bulk_invalid' => ':count item cannot be changed to :to. (current: :from)|:count items cannot be changed to :to. (current: :from)',
        ],
        // Bulk processing related
        'bulk_update' => [
            'at_least_one' => 'Please enter at least one of: order status, carrier, or tracking number.',
        ],
        // Search/list related
        'search_field' => [
            'in' => 'Please select a valid search field.',
        ],
        'member_type' => [
            'in' => 'Please select a valid member type.',
        ],
        'search_keyword' => [
            'string' => 'Search keyword must be a string.',
            'max' => 'Search keyword cannot exceed 200 characters.',
        ],
        'date_type' => [
            'in' => 'Please select a valid date type.',
        ],
        'start_date' => [
            'date' => 'Start date must be a valid date.',
        ],
        'end_date' => [
            'date' => 'End date must be a valid date.',
            'after_or_equal' => 'End date must be after or equal to start date.',
        ],
        'date_basis' => [
            'in' => 'The date basis must be site (the site time zone).',
        ],
        // Option status
        'option_status' => [
            'array' => 'Option status must be an array.',
            'string' => 'Option status must be a string.',
            'in' => 'Please select a valid option status.',
        ],
        // Shipping type
        'shipping_type' => [
            'array' => 'Shipping type must be an array.',
            'string' => 'Shipping type must be a string.',
            'in' => 'Please select a valid shipping type.',
        ],
        // Payment method
        'payment_method' => [
            'array' => 'Payment method must be an array.',
            'string' => 'Payment method must be a string.',
            'in' => 'Please select a valid payment method.',
        ],
        // Category
        'category_id' => [
            'integer' => 'Category ID must be an integer.',
        ],
        // Amount range
        'min_amount' => [
            'integer' => 'Minimum amount must be an integer.',
            'min' => 'Minimum amount must be at least 0.',
        ],
        'max_amount' => [
            'integer' => 'Maximum amount must be an integer.',
            'min' => 'Maximum amount must be at least 0.',
        ],
        // Shipping fee range
        'min_shipping_amount' => [
            'integer' => 'Minimum shipping fee must be an integer.',
            'min' => 'Minimum shipping fee must be at least 0.',
        ],
        'max_shipping_amount' => [
            'integer' => 'Maximum shipping fee must be an integer.',
            'min' => 'Maximum shipping fee must be at least 0.',
        ],
        // Shipping policy
        'shipping_policy_id' => [
            'integer' => 'Shipping policy ID must be an integer.',
        ],
        // Country codes
        'country_codes' => [
            'array' => 'Country codes must be an array.',
            'string' => 'Country code must be a string.',
            'size' => 'Country code must be 2 characters.',
        ],
        // Order device
        'order_device' => [
            'array' => 'Order device must be an array.',
            'string' => 'Order device must be a string.',
            'in' => 'Please select a valid order device.',
        ],
        // User ID
        'user_id' => [
            'integer' => 'User ID must be an integer.',
        ],
        // Orderer UUID
        'orderer_uuid' => [
            'uuid' => 'Orderer UUID format is invalid.',
        ],
        // Claim criteria filters (D22)
        'claim_presence' => [
            'in' => 'Claim presence filter must be one of none, any or active.',
        ],
        'claim_statuses' => [
            'array' => 'Claim status filter must be an array.',
            'in' => 'Please select a valid claim status.',
        ],
        'claim_cancel_types' => [
            'array' => 'Cancellation type filter must be an array.',
            'in' => 'Please select a valid cancellation type.',
        ],
        'claim_fault_types' => [
            'array' => 'Fault type filter must be an array.',
            'in' => 'Please select a valid fault type.',
        ],
        'claim_requested_from' => [
            'date' => 'Claim requested start date must be a valid date.',
        ],
        'claim_requested_to' => [
            'date' => 'Claim requested end date must be a valid date.',
            'after_or_equal' => 'Claim requested end date must be on or after the start date.',
        ],
        // Sorting and pagination
        'sort_by' => [
            'in' => 'Please select a valid sort field.',
        ],
        'sort_order' => [
            'in' => 'Sort order must be asc or desc.',
        ],
        'per_page' => [
            'integer' => 'Items per page must be an integer.',
            'min' => 'Items per page must be at least 10.',
            'max' => 'Items per page cannot exceed 100.',
        ],
        'page' => [
            'integer' => 'Page number must be an integer.',
            'min' => 'Page number must be at least 1.',
        ],
    ],

    // Order option quantity split validation
    'quantity_exceeds_available' => 'The change quantity exceeds the available quantity.',
    'quantity_min_one' => 'The change quantity must be at least 1.',

    // Order option bulk status change validation
    'order_options' => [
        'items' => [
            'required' => 'Please select options to change.',
            'min' => 'Please select at least one option.',
        ],
        'option_id' => [
            'required' => 'Option ID is required.',
            'exists' => 'The selected option does not exist.',
        ],
        'quantity' => [
            'required' => 'Please enter the change quantity.',
            'min' => 'The change quantity must be at least 1.',
        ],
        'status' => [
            'required' => 'Please select a status to change.',
            'in' => 'Please select a valid option status.',
        ],
    ],

    // Order validation messages (backward compatibility - order.* format)
    'order' => [
        'payment_method_unavailable' => 'This payment method is currently unavailable. Please choose another one.',
        'payment_method_not_selectable' => 'This payment method cannot be selected.',
        'payment_method_not_allowed_for_currency' => 'This payment method is not available for payments in :currency.',
        'ids' => [
            'required' => 'Please select orders to update.',
            'array' => 'Order IDs must be an array.',
            'min' => 'Please select at least one order.',
        ],
        'order_status' => [
            'required' => 'Please select an order status.',
            'in' => 'Please select a valid order status.',
        ],
        'carrier_id' => [
            'required' => 'Please select a carrier.',
            'exists' => 'The selected carrier does not exist.',
        ],
        'tracking_number' => [
            'required' => 'Please enter a tracking number.',
            'string' => 'Tracking number must be a string.',
            'max' => 'Tracking number cannot exceed 100 characters.',
        ],
        'not_found' => 'Order not found.',
        'cannot_update' => 'This order cannot be updated.',
        'cannot_cancel' => 'This order cannot be cancelled.',
        'cannot_refund' => 'This order cannot be refunded.',
        // Order creation (checkout) validation messages
        'orderer_name_required' => 'Please enter the orderer name.',
        'orderer_phone_required' => 'Please enter the orderer phone number.',
        'orderer_email_required' => 'Please enter the orderer email.',
        'orderer_email_invalid' => 'Please enter a valid email address.',
        'recipient_name_required' => 'Please enter the recipient name.',
        'recipient_phone_required' => 'Please enter the recipient phone number.',
        'recipient_phone_required_without' => 'Please enter either a mobile phone or landline number.',
        'recipient_tel_required_without' => 'Please enter either a mobile phone or landline number.',
        'zipcode_required' => 'Please enter the postal code.',
        'address_required' => 'Please enter the address.',
        'address_detail_required' => 'Please enter the detail address.',
        'address_line_1_required' => 'Please enter the address.',
        'intl_city_required' => 'Please enter the city.',
        'intl_postal_code_required' => 'Please enter the postal code.',
        'payment_method_required' => 'Please select a payment method.',
        'payment_method_invalid' => 'Please select a valid payment method.',
        'expected_total_amount_required' => 'Expected total amount is required.',
        'expected_total_amount_numeric' => 'Expected total amount must be a number.',
        'depositor_name_required' => 'Please enter the depositor name.',
        'dbank_bank_code_required' => 'Please select a bank.',
        'dbank_bank_name_required' => 'Bank name is required.',
        'dbank_account_number_required' => 'Account number is required.',
        'dbank_account_holder_required' => 'Account holder name is required.',
        'dbank_account_not_registered' => 'The selected deposit account is not available. Please choose a deposit account again.',
        'guest_lookup_password_required' => 'Please enter an order lookup password.',
        'guest_lookup_password_min' => 'The order lookup password must be at least 8 characters.',
        'guest_lookup_password_confirmed' => 'The order lookup password confirmation does not match.',
        'guest_lookup_password_confirmation_required' => 'Please confirm the order lookup password.',
        'cash_receipt_type_required' => 'Please select the cash receipt purpose.',
        'cash_receipt_type_invalid' => 'The selected cash receipt purpose is invalid.',
        'cash_receipt_identifier_type_required' => 'Please select the cash receipt identifier type.',
        'cash_receipt_identifier_type_invalid' => 'The selected cash receipt identifier type is invalid.',
        'cash_receipt_identifier_required' => 'Please enter the number to use for the cash receipt.',
        'refund_bank_required_with' => 'The refund account requires the bank, account number, and account holder.',
        'refund_bank_required_for_vbank' => 'A refund account is required for a paid virtual account order.',
        'refund_bank_required_for_manual_transfer' => 'This refund must be sent by bank transfer. Enter the account to refund to.',
        'desired_delivery_date_required' => 'Please choose a preferred delivery date.',
        'desired_delivery_date_invalid' => 'Please enter the preferred delivery date as YYYY-MM-DD.',
        'desired_delivery_date_out_of_range' => 'The preferred delivery date must be between :min and :max.',
        'guest_privacy_agreed_required' => 'Please agree to the collection and use of personal information.',
        'guest_privacy_text_changed' => 'The personal information notice has changed. Please review it and agree again.',
    ],

    // Guest order lookup verification validation messages
    'guest_order' => [
        'order_number_required' => 'Please enter the order number.',
        'orderer_phone_required' => 'Please enter the phone number.',
        'guest_lookup_password_required' => 'Please enter the order lookup password.',
    ],

    // Order bulk processing validation messages (backward compatibility)
    'order_bulk' => [
        'ids_required' => 'Please select orders to update.',
        'status_or_shipping_required' => 'Either order status or shipping information must be provided.',
        'invalid_status' => 'Invalid order status.',
        'invalid_carrier' => 'Invalid carrier.',
    ],

    // Order export validation messages
    'order_export' => [
        'format' => [
            'required' => 'Please select an export format.',
            'in' => 'Please select a valid export format.',
        ],
        'columns' => [
            'required' => 'Please select columns to export.',
            'array' => 'Columns must be an array.',
            'min' => 'Please select at least one column.',
        ],
    ],

    // Cart validation messages
    'cart' => [
        'quantity_limit_exceeded' => 'You can add up to :limit item per product to the cart. (requested: :attempted)|You can add up to :limit items per product to the cart. (requested: :attempted)',
        'ids_required' => 'Please select items to delete.',
        'ids_array' => 'Item IDs must be an array.',
        'ids_min' => 'Please select at least one item.',
        'item_not_found' => 'Cart item not found.',
        'product_id_required' => 'Please select a product.',
        'product_not_found' => 'Product not found.',
        'option_id_required' => 'Please select an option.',
        'option_not_found' => 'Option not found.',
        'quantity_required' => 'Please enter a quantity.',
        'quantity_min' => 'Quantity must be at least 1.',
        'quantity_max' => 'Quantity cannot exceed :max.',
        'items_required' => 'Please select items to add to cart.',
        'items_min' => 'Please select at least one item.',
        'selected_ids_array' => 'Selected cart item IDs must be an array.',
        'selected_ids_integer' => 'Selected cart item ID must be a number.',
        'selected_ids_min' => 'Selected cart item ID must be at least 1.',
        'cart_key_required' => 'Guest cart key is required.',
        'invalid_cart_key' => 'Invalid cart key format.',
        'login_required' => 'Login is required.',
    ],

    // Wishlist validation messages
    'wishlist' => [
        'product_id_required' => 'Please select a product.',
        'product_not_found' => 'Product not found.',
        'selected_ids_array' => 'Selected item IDs must be an array.',
        'selected_ids_integer' => 'Selected item ID must be a number.',
        'selected_ids_min' => 'Selected item ID must be at least 1.',
        'cart_key_required' => 'Guest cart key is required.',
        'invalid_cart_key' => 'Invalid cart key format.',
        'login_required' => 'Login is required.',
    ],

    // Checkout validation messages
    'checkout' => [
        'item_ids_required' => 'Please select items to order.',
        'item_ids_array' => 'Item IDs must be an array.',
        'item_ids_min' => 'Please select at least one item.',
        'use_points_integer' => 'Points must be a number.',
        'use_points_min' => 'Points must be at least 0.',
        'coupon_issue_ids_array' => 'Coupon IDs must be an array.',
        'coupon_issue_id_integer' => 'Coupon ID must be a number.',
        'item_coupons_array' => 'Item coupons must be an array.',
        'item_coupons_max' => 'You can apply up to :max coupons per item.',
        'item_coupon_integer' => 'Item coupon ID must be a number.',
        'item_coupon_not_found' => 'Item coupon not found.',
        'order_coupon_integer' => 'Order coupon ID must be a number.',
        'order_coupon_not_found' => 'Order coupon not found.',
        'shipping_coupon_integer' => 'Shipping coupon ID must be a number.',
        'shipping_coupon_not_found' => 'Shipping coupon not found.',
        'country_code_size' => 'Country code must be 2 characters.',
        'zipcode_max' => 'Zipcode cannot exceed 20 characters.',
        'region_max' => 'Region cannot exceed 100 characters.',
        'city_max' => 'City cannot exceed 100 characters.',
        'address_max' => 'Address cannot exceed 255 characters.',
    ],

    // Shipping policy validation messages
    'shipping_policy' => [
        'name' => [
            'required' => 'Please enter the shipping policy name.',
        ],
        // Claim settings (collection addresses + per-country claim fees - S6c)
        'claim_settings' => [
            'country_code' => [
                'required' => 'Please enter the country code.',
                'distinct' => 'Country codes are duplicated.',
                'exists' => 'The country code does not exist in this shipping policy\'s country settings.',
            ],
            'claim_fee_mode' => [
                'required' => 'Please select the claim shipping fee mode.',
                'enum' => 'Please select a valid claim shipping fee mode.',
            ],
            'fee' => [
                'numeric' => 'Claim shipping fee must be a number.',
                'min' => 'Claim shipping fee must be 0 or greater.',
            ],
            'recipient_name' => [
                'required' => 'Please enter the collection address recipient name.',
                'max' => 'Collection address recipient name may not exceed 100 characters.',
            ],
            'address1' => [
                'required' => 'Please enter the collection address.',
                'max' => 'Collection address may not exceed 255 characters.',
            ],
        ],
        'ids_required' => 'Please select shipping policies to update.',
        'ids_array' => 'Shipping policy IDs must be an array.',
        'ids_min' => 'Please select at least one shipping policy.',
        'id_integer' => 'Shipping policy ID must be a number.',
        'id_exists' => 'Shipping policy not found.',
        'is_active_required' => 'Please select active status.',
        'is_active_boolean' => 'Active status must be true or false.',
        'base_fee_zero_not_allowed' => 'Shipping fee cannot be 0 for non-free shipping policies.',
        'custom_shipping_name_required' => 'Please enter a shipping method name when selecting custom.',
        'ranges' => [
            'first_min_zero' => 'The first tier must start at 0.',
            'last_max_unlimited' => 'The last tier must have no upper limit.',
            'continuity' => 'Ranges are not continuous.',
            'min_less_than_max' => 'The minimum must be less than the maximum.',
            'fee_non_negative' => 'The fee must be 0 or greater.',
            'fee_required' => 'Please enter the tier fee.',
            'tier_min_non_negative' => 'The tier start value must be 0 or greater.',
            'tier_max_non_negative' => 'The tier end value must be 0 or greater.',
            'unit_value_min' => 'The tier unit value must be greater than 0.',
            'tiers_required' => 'A range-based charge policy requires at least one tier.',
            'middle_max_required' => 'Every tier except the last one must have an end value.',
            'tier_value_integer' => 'Quantity tier start and end values must be integers.',
            'unit_value_required' => 'A per-unit charge policy requires a unit value.',
        ],
        'free_threshold_required' => 'A conditional free shipping policy requires a free shipping threshold.',
        'extra_fee' => [
            'zipcode_format' => 'The postal code must be in one of these formats: "63000", "63000-63999", "63*".',
        ],
        'country_settings' => [
            'required' => 'Please add at least one country shipping setting.',
            'min' => 'Please add at least one country shipping setting.',
            'country_code' => [
                'required' => 'Please select a country.',
                'distinct' => 'The country is duplicated.',
            ],
            'shipping_method' => [
                'required' => 'Please select a shipping method.',
                'in' => 'Please select a valid shipping method.',
            ],
            'charge_policy' => [
                'required' => 'Please select a charge policy.',
                'in' => 'Please select a valid charge policy.',
            ],
            'base_fee' => [
                'numeric' => 'The base fee must be a number.',
                'min' => 'The base fee must be 0 or greater.',
            ],
            'free_threshold' => [
                'numeric' => 'The free shipping threshold must be a number.',
                'min' => 'The free shipping threshold must be 0 or greater.',
            ],
            'api_endpoint' => [
                'url' => 'The URL format is invalid.',
                'required' => 'Please enter the API URL when the calculation API policy is selected.',
            ],
            'api_request_fields' => [
                'in' => 'Unsupported request field.',
            ],
            'api_config' => [
                'http_method_in' => 'Unsupported HTTP method.',
                'auth_type_in' => 'Unsupported authentication type.',
                'auth_header_name_required' => 'Please enter a header name for custom header authentication.',
                'auth_header_name_format' => 'The header name contains invalid characters.',
                'response_type_in' => 'Unsupported response type.',
                'field_map_format' => 'The external key name contains invalid characters.',
            ],
            'extra_fee_enabled' => [
                'required' => 'Please select whether to use extra fees.',
            ],
            'is_active' => [
                'required' => 'Please select the active status.',
            ],
        ],
    ],

    // Extra fee template validation messages
    'extra_fee_template' => [
        'zipcode_required' => 'Please enter the zipcode.',
        'zipcode_unique' => 'This zipcode is already registered.',
        'zipcode_max' => 'Zipcode cannot exceed 10 characters.',
        'zipcode_format' => 'Zipcode must contain only numbers and hyphens (-). (e.g., 12345 or 12345-12399)',
        'fee_required' => 'Please enter the extra fee.',
        'fee_numeric' => 'Extra fee must be a number.',
        'fee_min' => 'Extra fee must be at least 0.',
        'ids_required' => 'Please select items to update.',
        'ids_array' => 'Item IDs must be an array.',
        'ids_min' => 'Please select at least one item.',
        'id_not_found' => 'Item not found.',
        'is_active_required' => 'Please select active status.',
        'is_active_boolean' => 'Active status must be true or false.',
        'items_required' => 'Please enter items to register.',
        'items_array' => 'Items must be an array.',
        'items_min' => 'Please enter at least one item.',
        'items_max' => 'You can register up to 100 items at once.',
        'item_zipcode_required' => 'Please enter the zipcode.',
        'item_fee_required' => 'Please enter the extra fee.',
    ],

    // Product common info validation messages
    'product_common_info' => [
        'name_required' => 'Please enter the common info name.',
        'name_max' => 'Common info name cannot exceed 100 characters.',
        'content_mode_invalid' => 'Please select a valid content mode (text or html).',
    ],

    // Coupon issues list validation messages
    'coupon_issues' => [
        'user_id_integer' => 'User ID must be an integer.',
        'user_id_exists' => 'User not found.',
        'status_in' => 'Invalid status value.',
        'per_page_integer' => 'Items per page must be an integer.',
        'per_page_min' => 'Items per page must be at least 1.',
        'per_page_max' => 'Items per page cannot exceed 100.',
    ],

    // Search preset validation messages
    'search_preset' => [
        'target_screen_in' => 'Invalid target screen.',
    ],

    // Category reorder validation messages
    'category_reorder' => [
        'parent_menus_required' => 'Parent menus or child menus data is required.',
        'parent_menus_array' => 'Parent menus must be an array.',
        'id_required' => 'Category ID is required.',
        'id_integer' => 'Category ID must be an integer.',
        'id_exists' => 'Category not found.',
        'order_required' => 'Order value is required.',
        'order_integer' => 'Order value must be an integer.',
        'order_min' => 'Order value must be at least 0.',
    ],

    // Review validation messages (admin)
    'reviews' => [
        'search_field' => [
            'in' => 'Please select a valid search field.',
        ],
        'search_keyword' => [
            'string' => 'Search keyword must be a string.',
            'max' => 'Search keyword cannot exceed :max characters.',
        ],
        'rating' => [
            'in' => 'Please select a valid rating.',
            'required' => 'Please select a rating.',
            'integer' => 'Rating must be an integer.',
            'min' => 'Rating must be at least :min.',
            'max' => 'Rating cannot exceed :max.',
        ],
        'reply_status' => [
            'in' => 'Please select a valid reply status.',
        ],
        'has_photo' => [
            'boolean' => 'Photo review filter must be true or false.',
        ],
        'status' => [
            'in' => 'Please select a valid review status.',
            'required' => 'Please select a review status.',
            'required_if' => 'Please select a review status when changing status.',
        ],
        'start_date' => [
            'date' => 'Start date must be a valid date.',
        ],
        'end_date' => [
            'date' => 'End date must be a valid date.',
            'after_or_equal' => 'End date must be after or equal to start date.',
        ],
        'sort_by' => [
            'in' => 'Please select a valid sort field.',
        ],
        'sort_order' => [
            'in' => 'Sort order must be asc or desc.',
        ],
        'per_page' => [
            'integer' => 'Items per page must be an integer.',
            'min' => 'Items per page must be at least :min.',
            'max' => 'Items per page cannot exceed :max.',
        ],
        'page' => [
            'integer' => 'Page number must be an integer.',
            'min' => 'Page number must be at least 1.',
        ],
        // Review submission (user)
        'product_id' => [
            'required' => 'Please select a product.',
            'exists' => 'Product not found.',
        ],
        'order_option_id' => [
            'required' => 'Please select the ordered item to review.',
            'exists' => 'Ordered item not found.',
        ],
        'content' => [
            'required' => 'Please enter the review content.',
            'min' => 'Review content must be at least :min characters.',
            'max' => 'Review content may not be greater than :max characters.',
        ],
        'content_mode' => [
            'in' => 'Please select a valid review content format.',
        ],
        // Review reply (admin)
        'reply_content' => [
            'required' => 'Please enter the reply content.',
            'min' => 'Reply content must be at least :min characters.',
            'max' => 'Reply content may not be greater than :max characters.',
        ],
        'reply_content_mode' => [
            'in' => 'Please select a valid reply content format.',
        ],
        // Bulk review actions (admin)
        'ids' => [
            'required' => 'Please select reviews to process.',
            'array' => 'Review IDs must be an array.',
            'min' => 'Please select at least one review.',
            'integer' => 'Review ID must be an integer.',
            'exists' => 'Review not found.',
        ],
        'action' => [
            'required' => 'Please select an action.',
            'in' => 'Please select a valid action.',
        ],
        'reject_reason' => [
            'string' => 'The rejection reason must be text.',
            'max' => 'The rejection reason may not exceed :max characters.',
        ],
    ],

    // Public product list validation messages
    'public_product' => [
        'category_id' => [
            'integer' => 'Category ID must be an integer.',
        ],
        'category_slug' => [
            'string' => 'Category slug must be a string.',
            'max' => 'Category slug cannot exceed :max characters.',
        ],
        'brand_id' => [
            'integer' => 'Brand ID must be an integer.',
        ],
        'search' => [
            'string' => 'Search term must be a string.',
            'max' => 'Search term cannot exceed :max characters.',
        ],
        'label' => [
            'regex' => 'Labels must be URL names (lowercase letters, numbers, hyphens) joined with commas.',
            'max' => 'A label URL name may not be longer than :max characters.',
            'count' => 'You can select up to :max labels.',
        ],
        'sort' => [
            'in' => 'Please select a valid sort option.',
        ],
        'min_price' => [
            'integer' => 'Minimum price must be an integer.',
            'min' => 'Minimum price must be at least 0.',
        ],
        'max_price' => [
            'integer' => 'Maximum price must be an integer.',
            'min' => 'Maximum price must be at least 0.',
        ],
        'per_page' => [
            'integer' => 'Items per page must be an integer.',
            'min' => 'Items per page must be at least :min.',
            'max' => 'Items per page cannot exceed :max.',
        ],
        'limit' => [
            'integer' => 'Limit must be an integer.',
            'min' => 'Limit must be at least :min.',
            'max' => 'Limit cannot exceed :max.',
        ],
        'ids' => [
            'string' => 'Product IDs must be a string.',
            'max' => 'Product IDs cannot exceed :max characters.',
        ],
    ],

    // Public review list validation messages
    'public_review' => [
        'sort' => [
            'in' => 'Please select a valid sort option.',
        ],
        'photo_only' => [
            'boolean' => 'Photo only filter must be true or false.',
        ],
        'page' => [
            'integer' => 'Page number must be an integer.',
            'min' => 'Page number must be at least 1.',
        ],
        'per_page' => [
            'integer' => 'Items per page must be an integer.',
            'min' => 'Items per page must be at least :min.',
            'max' => 'Items per page cannot exceed :max.',
        ],
        'rating' => [
            'in' => 'Please select a valid rating.',
        ],
    ],

    // User coupon validation messages
    'settings_attributes' => [
        'auto_confirm_days' => 'auto confirmation days',
        'auto_confirm_notice_days' => 'auto confirmation notice days',
        'coupon_expiry_notification_days_before' => 'coupon expiry notice days',
        'birthday_field_key' => 'member field used as birthday',
        'content_media_max_per_document' => 'maximum media per document',
        'content_media_max_size_mb' => ':kind maximum size',
        'content_media_extensions' => ':kind allowed extensions',
        'sale_discount_stack_policy' => 'sale discount stacking policy',
        'preselect_best_coupons' => 'coupon preselection at checkout',
        'related_fill_mode' => 'Related products fill mode',
        'show_view_count' => 'Show view count to customers',
        'meta_exhibition_title' => 'Exhibition Page Title',
        'meta_exhibition_description' => 'Exhibition Page Description',
        'seo_exhibition' => 'Exhibition SEO',
        'meta_label_title' => 'Label Page Title',
        'meta_label_description' => 'Label Page Description',
        'seo_label' => 'Label Page SEO',
        'hosting_provider' => 'Hosting Provider',
        'personal_payment' => 'personal payment settings',
        'personal_payment_methods' => 'personal payment methods',
        'personal_payment_default_expire_days' => 'personal payment default validity period',
        'show_business_footer' => 'Show Business Information',
        'author_name_masking' => 'Public Review Author Name Masking',
        'signup_earn_enabled' => 'Signup Bonus Enabled',
        'signup_earn_amount' => 'Signup Bonus Amount',
        'no_earn_when_points_used' => 'No Earning When Mileage Is Used',
        'min_product_total_for_use_enabled' => 'Minimum Product Total for Use Enabled',
        'min_product_total_for_use' => 'Minimum Product Total for Use',
        'product_total' => 'Product Total',
        'no_earn_payment_methods' => 'Payment Methods Without Earning',
        'require_approval' => 'Show After Admin Approval',
        'guest_cart_enabled' => 'Allow Guest Cart',
        'guest_checkout_enabled' => 'Allow Guest Checkout',
        'guest_privacy_consent' => 'Guest Order Privacy Consent Text',
        'desired_delivery_min_days' => 'Earliest Preferred Delivery Date (Days After Order)',
        'desired_delivery_window_days' => 'Preferred Delivery Date Selectable Period (Days)',
    ],
    'user_coupon_attributes' => [
        'coupon_ids' => 'coupon ID list',
    ],
    'bulk_label_attributes' => [
        'ids' => 'target products',
        'action' => 'attach/detach',
        'label_ids' => 'labels',
        'start_date' => 'start date',
        'end_date' => 'end date',
    ],
    'public_list_attributes' => [
        'sort' => 'sort order',
        'label' => 'label',
        'limit' => 'number of items',
        'photo_only' => 'photo reviews only',
        'rating' => 'rating',
        'exclude_sold_out' => 'exclude sold out',
    ],
    'user_coupon' => [
        'status' => [
            'in' => 'Please select a valid coupon status.',
        ],
        'per_page' => [
            'integer' => 'Items per page must be an integer.',
            'min' => 'Items per page must be at least :min.',
            'max' => 'Items per page cannot exceed :max.',
        ],
        'product_ids' => [
            'array' => 'Product IDs must be an array.',
        ],
        'product_ids_item' => [
            'integer' => 'Product ID must be an integer.',
        ],
    ],

    // User mileage validation messages
    'user_mileage' => [
        'order_amount' => [
            'required' => 'Order amount is required.',
            'integer' => 'Order amount must be an integer.',
            'min' => 'Order amount must be at least 0.',
        ],
    ],

    // Public asset disk (validated against the core catalog)
    'public_asset_disk_invalid' => 'Please select a valid public asset disk.',

    // Field name translations (Laravel standard)
    'attributes' => [
        'zero_price_check' => 'Zero price check',
        'time_sale' => [
            'name' => 'time sale name',
            'starts_at' => 'start time',
            'ends_at' => 'end time',
            'discount_type' => 'discount type',
            'quota_mode' => 'limited quantity',
            'sold_out_action' => 'sold-out action',
            'per_user_limit' => 'per-customer limit',
            'products' => 'sale products',
            'product' => 'product',
            'product_discount_type' => 'product discount type',
            'sale_price' => 'sale price',
            'discount_rate' => 'discount rate',
            'quota' => 'quantity',
            'is_visible' => 'visibility',
            'grade_rates' => 'extra rates by grade',
            'grade_rate_grade' => 'grade for extra rate',
            'grade_rate' => 'extra rate for grade',
            'grade_rate_type' => 'extra discount type for grade',
            'grade_rate_amount' => 'extra discount amount for grade',
            'grade_rate_max' => 'maximum extra discount for grade',
            'discount_amount' => 'discount amount',
            'max_discount_amount' => 'maximum discount',
            'conditions' => 'sale conditions',
            'exclusive' => 'exclusive with other discounts',
            'coupon_blocked' => 'coupon use blocked',
            'allow_guest' => 'allow guest purchase',
            'badge_text' => 'badge text',
            'notify_enabled' => 'start notification',
            'rounding' => 'discount rounding',
            'rounding_unit' => 'rounding unit',
            'rounding_method' => 'rounding method',
            'sort_order' => 'product order',
            'search' => 'search keyword',
            'ids' => 'selected time sales',
            'except_id' => 'time sale to exclude',
        ],
        'member_grade' => [
            'name' => 'grade name',
            'rank' => 'grade rank',
            'badge_color' => 'badge color',
            'shipping_benefit_threshold' => 'free shipping threshold',
            'name_locale' => 'grade name (per language)',
            'badge_icon_spec' => 'badge icon',
            'benefit_text' => 'benefit text',
            'is_signup_default' => 'default signup grade',
            'is_invite_only' => 'invite only',
            'transition_mode' => 'grade change mode',
            'condition_logic' => 'condition logic',
            'conditions' => 'grade conditions',
            'earn_bonus_type' => 'bonus earn type',
            'earn_bonus_value' => 'bonus earn value',
            'shipping_benefit_type' => 'shipping benefit',
            'shipping_benefit_overseas' => 'include overseas shipping',
            'periodic_mileage' => 'periodic mileage',
            'periodic_mileage_amount' => 'periodic mileage amount',
            'periodic_mileage_cycle' => 'periodic mileage cycle',
            'periodic_mileage_cycle_day' => 'periodic mileage payout day',
            'periodic_mileage_expiry_days' => 'periodic mileage expiry (days)',
            'promotion_mileage' => 'promotion mileage',
            'discount_rules' => 'grade discount rules',
            'discount_rule_name' => 'discount rule name',
            'discount_rule_type' => 'discount type',
            'discount_rule_value' => 'discount value',
            'discount_rule_max_amount' => 'maximum discount amount',
            'discount_rule_conditions' => 'discount conditions',
            'discount_rule_exclusive' => 'exclusive with other discounts',
            'discount_rule_rounding' => 'discount rounding',
            'discount_rule_is_active' => 'discount rule active',
            'discount_rule_sort_order' => 'discount rule order',
            'user_ids' => 'target members',
            'user_id' => 'member',
            'grade_id' => 'grade',
            'lock' => 'grade lock',
            'locked_until' => 'lock end date',
            'locked' => 'locked',
            'reason' => 'reason',
            'move_to_grade_id' => 'destination grade',
            'search' => 'search keyword',
            'direction' => 'change direction',
            'ids' => 'target items',
            'id' => 'target item',
            'grade_ids' => 'grade order',
        ],
        // Common DiscountConditionSet field names (DiscountConditionRules::attributes)
        'discount_condition' => [
            'conditions' => 'discount conditions',
            'targets' => 'targets',
            'target_product_ids' => 'target products',
            'target_category_ids' => 'target categories',
            'target_exhibition_ids' => 'target exhibitions',
            'target_brand_ids' => 'target brands',
            'target_label_ids' => 'target product labels',
            'excludes' => 'exclusions',
            'exclude_product_ids' => 'excluded products',
            'exclude_category_ids' => 'excluded categories',
            'exclude_brand_ids' => 'excluded brands',
            'exclude_already_discounted' => 'exclude already discounted products',
            'period' => 'period',
            'period_from' => 'period start date',
            'period_to' => 'period end date',
            'recurrence' => 'recurrence',
            'recurrence_type' => 'recurrence type',
            'recurrence_days' => 'recurrence days',
            'time_window' => 'time window',
            'time_window_from' => 'time window start',
            'time_window_to' => 'time window end',
            'birthday_month' => 'birthday month members',
            'min_amount' => 'minimum order amount',
            'min_quantity' => 'minimum order quantity',
            'max_discount_per_order' => 'maximum discount per order',
            'max_discount_per_member_month' => 'maximum discount per member per month',
            'payment_methods' => 'payment methods',
            'shipping_countries' => 'shipping countries',
            'devices' => 'devices',
        ],
        'member_grade_policy' => [
            'amount_basis' => 'amount basis',
            'min_order_amount_for_count' => 'minimum order amount to count',
            'period' => 'performance period',
            'period_type' => 'period type',
            'period_rolling_value' => 'rolling period length',
            'period_rolling_unit' => 'rolling period unit',
            'period_calendar_unit' => 'calendar period unit',
            'timing' => 'grade update timing',
            'schedule' => 'evaluation schedule',
            'schedule_cycle' => 'evaluation cycle',
            'schedule_weekday' => 'evaluation weekday',
            'schedule_day' => 'evaluation day',
            'schedule_month' => 'evaluation month',
            'demotion_mode' => 'demotion mode',
            'min_hold_months' => 'minimum hold (months)',
            'demotion_requires_approval' => 'demotion requires approval',
            'demotion_notice_days' => 'demotion notice days',
            'earn_bonus_on_option_value' => 'bonus earn on option price',
            'show_grade_price' => 'show grade price',
        ],
        'content_media' => [
            'owner_type' => 'content media owner type',
            'file' => 'content media file',
            'temp_key' => 'temporary key',
        ],
        'content_media_temp_key' => 'content media temporary key',
        // Manual paid transition confirm items (Q13·Q14)
        'apply_stock_deduction' => 'stock deduction',
        'apply_mileage_deduction' => 'used mileage deduction',
        'record_paid_amount' => 'paid amount record',

        // Admin user list extension filters
        'user_filter_grade_ids' => 'member grade',
        'user_filter_grade_locked' => 'locked grade only',
        'user_filter_mileage_min' => 'minimum mileage balance',
        'user_filter_mileage_max' => 'maximum mileage balance',
        'user_filter_shipping_country' => 'shipping address country',
        'user_filter_has_address' => 'shipping address registered',

        // Public asset storage
        'basic_info.public_asset_disk' => 'Public asset disk',

        // Shipping policy country settings
        'country_settings' => 'Country settings',
        'country_settings.*.country_code' => 'Country',
        'country_settings.*.shipping_method' => 'Shipping method',
        'country_settings.*.currency_code' => 'Currency',
        'country_settings.*.charge_policy' => 'Charge policy',
        'country_settings.*.base_fee' => 'Base fee',
        'country_settings.*.free_threshold' => 'Free shipping threshold',
        'country_settings.*.ranges.unit_value' => 'Tier unit value',
        'country_settings.*.ranges.tiers.*.min' => 'Tier start value',
        'country_settings.*.ranges.tiers.*.max' => 'Tier end value',
        'country_settings.*.ranges.tiers.*.fee' => 'Tier fee',
        'country_settings.*.api_endpoint' => 'Calculation API URL',
        'country_settings.*.api_config.http_method' => 'HTTP method',
        'country_settings.*.api_config.auth_type' => 'Authentication type',
        'country_settings.*.api_config.auth_token' => 'Authentication token',
        'country_settings.*.api_config.auth_header_name' => 'Authentication header name',
        'country_settings.*.api_config.response_type' => 'Response type',
        'country_settings.*.api_config.response_path' => 'Response fee path',
        'country_settings.*.extra_fee_settings.*.zipcode' => 'Zip code',
        'country_settings.*.extra_fee_settings.*.fee' => 'Extra fee',

        // Review settings
        'review_settings.write_deadline_days' => 'Review write deadline (days)',
        'review_settings.max_images' => 'Max review images',
        'review_settings.max_image_size_mb' => 'Max review image size (MB)',
        'review_settings.author_name_masking' => 'Public review author name masking',

        // Product display settings
        'product_display.related_order' => 'Related products order',
        'product_display.related_cache_hours' => 'Related products refresh interval',
        'product_display.related_fill_mode' => 'Related products fill mode',

        // Claim settings
        'claim.exchange_reasons' => 'Exchange reasons',
        'claim.exchange_reasons.*.code' => 'Exchange reason code',
        'claim.exchange_reasons.*.name' => 'Exchange reason name',
        'claim.exchange_reasons.*.fault_type' => 'Exchange reason fault type',
        'claim.return_reasons' => 'Return reasons',
        'claim.return_reasons.*.code' => 'Return reason code',
        'claim.return_reasons.*.name' => 'Return reason name',
        'claim.return_reasons.*.fault_type' => 'Return reason fault type',
        'claim.refund_reasons' => 'Refund reasons',
        'claim.refund_reasons.*.code' => 'Refund reason code',
        'claim.refund_reasons.*.name' => 'Refund reason name',
        'claim.refund_reasons.*.fault_type' => 'Refund reason fault type',

        // Basic info
        'basic_info' => 'Basic Information',
        'basic_info.shop_name' => 'Shop Name',
        'basic_info.route_path' => 'Route Path',
        'basic_info.company_name' => 'Company Name',
        'basic_info.business_number_1' => 'Business Number',
        'basic_info.business_number_2' => 'Business Number',
        'basic_info.business_number_3' => 'Business Number',
        'basic_info.ceo_name' => 'CEO Name',
        'basic_info.business_type' => 'Business Type',
        'basic_info.business_category' => 'Business Category',
        'basic_info.zipcode' => 'Zip Code',
        'basic_info.base_address' => 'Base Address',
        'basic_info.detail_address' => 'Detail Address',
        'basic_info.phone_1' => 'Phone Number',
        'basic_info.phone_2' => 'Phone Number',
        'basic_info.phone_3' => 'Phone Number',
        'basic_info.fax_1' => 'Fax Number',
        'basic_info.fax_2' => 'Fax Number',
        'basic_info.fax_3' => 'Fax Number',
        'basic_info.email_id' => 'Email',
        'basic_info.email_domain' => 'Email',
        'basic_info.privacy_officer' => 'Privacy Officer',
        'basic_info.privacy_officer_email' => 'Privacy Officer Email',
        'basic_info.mail_order_number' => 'Mail Order Business Number',
        'basic_info.telecom_number' => 'Telecom Business Number',
        // 내보내기
        'basic_info.export_retention_days' => 'Export File Retention',

        // Language/Currency settings
        'language_currency' => 'Language/Currency Settings',
        'language_currency.default_currency' => 'Default Currency',
        'language_currency.currencies' => 'Currencies',
        'language_currency.currencies.*.code' => 'Currency Code',
        'language_currency.currencies.*.name' => 'Currency Name',
        'language_currency.currencies.*.name.*' => 'Currency Name',
        'language_currency.currencies.*.exchange_rate' => 'Exchange Rate',
        'language_currency.currencies.*.base_unit' => 'Base Unit',
        'language_currency.currencies.*.rounding_unit' => 'Rounding Unit',
        'language_currency.currencies.*.rounding_method' => 'Rounding Method',
        'language_currency.currencies.*.decimal_places' => 'Decimal Places',
        'language_currency.currencies.*.locales' => 'Languages',
        'language_currency.currencies.*.locales.*' => 'Languages',

        // Mileage settings
        'mileage.default_earn_rate' => 'Default Earn Rate',
        'mileage.earn_trigger' => 'Earn Trigger',
        'mileage.earn_delay_days' => 'Earn Delay Days',
        'mileage.currency_rules.*.currency_code' => 'Currency Code',
        'mileage.currency_rules.*.point_value' => 'Value Per Point',
        'mileage.currency_rules.*.min_use_amount' => 'Minimum Use Amount',
        'mileage.currency_rules.*.use_unit' => 'Use Unit',
        'mileage.currency_rules.*.max_use_percent' => 'Max Use Percent',
        'mileage.currency_rules.*.max_use_value' => 'Max Use Amount',
        'mileage.currency_rules.*.earn_rounding_unit' => 'Earning Rounding Unit',
        'mileage.currency_rules.*.earn_rounding_method' => 'Earning Rounding Method',
        'mileage.expiry_days' => 'Expiry Days',
        'mileage.expiry_notification_days_before' => 'Expiry Notification Days',
        'basic_info.hosting_provider' => 'Hosting Provider',
        'basic_info.show_business_footer' => 'Show Business Information',
        'mileage.signup_earn_enabled' => 'Signup Bonus Enabled',
        'mileage.signup_earn_amount' => 'Signup Bonus Amount',
        'mileage.no_earn_when_points_used' => 'No Earning When Mileage Is Used',
        'mileage.min_product_total_for_use_enabled' => 'Minimum Product Total for Use Enabled',
        'mileage.min_product_total_for_use' => 'Minimum Product Total for Use',
        'product_total' => 'Product Total',

        // SEO settings
        'seo' => 'SEO Settings',
        'seo.meta_main_title' => 'Main Page Title',
        'seo.meta_main_description' => 'Main Page Description',
        'seo.meta_category_title' => 'Category Page Title',
        'seo.meta_category_description' => 'Category Page Description',
        'seo.meta_exhibition_title' => 'Exhibition Page Title',
        'seo.meta_exhibition_description' => 'Exhibition Page Description',
        'seo.seo_exhibition' => 'Exhibition SEO',
        'seo.meta_label_title' => 'Label Page Title',
        'seo.meta_label_description' => 'Label Page Description',
        'seo.seo_label' => 'Label Page SEO',
        'seo.meta_search_title' => 'Search Page Title',
        'seo.meta_search_description' => 'Search Page Description',
        'seo.meta_product_title' => 'Product Page Title',
        'seo.meta_product_description' => 'Product Page Description',
        'seo.meta_shop_index_title' => 'Shop Main Page Title',
        'seo.meta_shop_index_description' => 'Shop Main Page Description',
        'seo.seo_shop_index' => 'Shop Main Page SEO',
        'seo.seo_user_agents' => 'SEO User Agents',

        // Order settings
        'order_settings.payment_methods' => 'Payment Methods',
        'order_settings.payment_methods.*.id' => 'Payment Method ID',
        'order_settings.payment_methods.*.sort_order' => 'Payment Method Sort Order',
        'order_settings.payment_methods.*.is_active' => 'Payment Method Active Status',
        'order_settings.payment_methods.*.min_order_amount' => 'Minimum Order Amount',
        'order_settings.payment_methods.*.stock_deduction_timing' => 'Stock Deduction Timing',
        'order_settings.banks' => 'Bank List',
        'order_settings.bank_accounts' => 'Bank Accounts',
        'order_settings.bank_accounts.*.bank_code' => 'Bank Code',
        'order_settings.bank_accounts.*.account_number' => 'Account Number',
        'order_settings.bank_accounts.*.account_holder' => 'Account Holder',
        'order_settings.bank_accounts.*.is_active' => 'Account Active Status',
        'order_settings.bank_accounts.*.is_default' => 'Default Account',
        'order_settings.auto_cancel_expired' => 'Auto Cancel Unpaid Orders',
        'order_settings.auto_cancel_days' => 'Auto Cancel Days',
        'order_settings.pending_order_expire_minutes' => 'Pending Payment Order Expiry (minutes)',
        'order_settings.cart_expiry_days' => 'Cart Expiry Days',
        'order_settings.default_pg_provider' => 'Default PG Provider',
        'order_settings.payment_methods.*.pg_provider' => 'PG Provider',
        'order_settings.stock_restore_on_cancel' => 'Restore Stock on Cancel',

        // Order information
        'order_number' => 'Order Number',
        'order_status' => 'Order Status',
        'payment_status' => 'Payment Status',
        'payment_method' => 'Payment Method',
        'total_amount' => 'Total Amount',
        'total_paid_amount' => 'Total Paid Amount',
        'ordered_at' => 'Order Date',
        'paid_at' => 'Payment Date',
        'carrier_id' => 'Carrier',
        'tracking_number' => 'Tracking Number',
        'shipping_status' => 'Shipping Status',
        'shipping_type' => 'Shipping Type',
        'orderer_name' => 'Orderer Name',
        'orderer_phone' => 'Orderer Phone',
        'orderer_email' => 'Orderer Email',
        'recipient_name' => 'Recipient Name',
        'recipient_phone' => 'Recipient Phone',
        'recipient_zipcode' => 'Zip Code',
        'recipient_address' => 'Shipping Address',
        'recipient_detail_address' => 'Detail Address',
        'recipient_country_code' => 'Country Code',
        'delivery_memo' => 'Delivery Memo',
        'address_id' => 'Address',

        // Product labels
        'label_name' => 'Label Name',
        'label_color' => 'Label Color',
        'label_slug' => 'label URL name',
        'label_order' => 'label order',
        'is_active' => 'Active Status',
        'sort_order' => 'Sort Order',

        // Claim reason
        'claim_reason_type' => 'Claim Type',
        'claim_reason_code' => 'Claim Reason Code',
        'claim_reason_name' => 'Claim Reason Name',
        'claim_reason_fault_type' => 'Fault Type',
        'claim_reason_is_user_selectable' => 'User Selectable',
        'claim_reason_is_active' => 'Active Status',
        'claim_reason_sort_order' => 'Sort Order',
        'claim_reason_search' => 'Search Term',

        // Multilingual name fields (field name in the current-locale-required message)
        'category_name' => 'Category Name',
        'brand_name' => 'Brand Name',
        'coupon_name' => 'Coupon Name',
        'coupon_total_quantity' => 'Issue Quantity',
        'coupon_per_user_limit' => 'Issue Limit per Member',
        'coupon_valid_days' => 'Valid Days',
        'coupon_min_order_amount' => 'Minimum Order Amount',
        'coupon_discount_max_amount' => 'Maximum Discount Amount',
        'coupon_discount_value' => 'Discount Value',
        'common_info_name' => 'Common Info Name',
        'notice_template_name' => 'Product Group Name',
        'notice_template_field_name' => 'Item Name',
        'notice_template_field_content' => 'Item Content',
        'shipping_carrier_name' => 'Carrier Name',
        'shipping_policy_name' => 'Shipping Policy Name',
        'shipping.carriers.*.name' => 'Carrier name',
        'shipping.types.*.name' => 'Shipping type name',
        'category_seller_email' => 'Seller Email',
        'category_default_stock_quantity' => 'Default Stock',
        'category_manager_uuids' => 'Managers',
    ],

    // Field-specific custom validation messages
    'custom' => [
        'basic_info' => [
            'shop_name' => [
                'required' => 'Shop name is required.',
                'string' => 'Shop name must be a string.',
                'max' => 'Shop name cannot exceed 255 characters.',
            ],
            'route_path' => [
                'required' => 'Route path is required.',
                'string' => 'Route path must be a string.',
                'max' => 'Route path cannot exceed 100 characters.',
            ],
            'no_route' => [
                'boolean' => 'No route option must be true or false.',
            ],
            'company_name' => [
                'string' => 'Company name must be a string.',
                'max' => 'Company name cannot exceed 255 characters.',
            ],
            'business_number' => [
                'string' => 'Business number must be a string.',
                'max' => 'Business number format is invalid.',
            ],
            'ceo_name' => [
                'string' => 'CEO name must be a string.',
                'max' => 'CEO name cannot exceed 100 characters.',
            ],
            'business_type' => [
                'string' => 'Business type must be a string.',
                'max' => 'Business type cannot exceed 100 characters.',
            ],
            'business_category' => [
                'string' => 'Business category must be a string.',
                'max' => 'Business category cannot exceed 255 characters.',
            ],
            'zipcode' => [
                'string' => 'Zip code must be a string.',
                'max' => 'Zip code cannot exceed 10 characters.',
            ],
            'base_address' => [
                'string' => 'Base address must be a string.',
                'max' => 'Base address cannot exceed 500 characters.',
            ],
            'detail_address' => [
                'string' => 'Detail address must be a string.',
                'max' => 'Detail address cannot exceed 255 characters.',
            ],
            'phone' => [
                'string' => 'Phone number must be a string.',
                'max' => 'Phone number format is invalid.',
            ],
            'fax' => [
                'string' => 'Fax number must be a string.',
                'max' => 'Fax number format is invalid.',
            ],
            'email_id' => [
                'string' => 'Email ID must be a string.',
                'max' => 'Email ID cannot exceed 100 characters.',
            ],
            'email_domain' => [
                'string' => 'Email domain must be a string.',
                'max' => 'Email domain cannot exceed 100 characters.',
            ],
            'privacy_officer' => [
                'string' => 'Privacy officer must be a string.',
                'max' => 'Privacy officer cannot exceed 100 characters.',
            ],
            'privacy_officer_email' => [
                'email' => 'Please enter a valid email address.',
                'max' => 'Privacy officer email cannot exceed 255 characters.',
            ],
            'mail_order_number' => [
                'string' => 'Mail order business number must be a string.',
                'max' => 'Mail order business number cannot exceed 100 characters.',
            ],
            'telecom_number' => [
                'string' => 'Telecom business number must be a string.',
                'max' => 'Telecom business number cannot exceed 100 characters.',
            ],
            // 내보내기
            'export_retention_days' => [
                'integer' => 'Export file retention must be a number.',
                'min' => 'Export file retention (days) must be at least :min.',
                'max' => 'Export file retention cannot exceed :max days.',
            ],
        ],
        'user_currency' => [
            'required' => 'Please select a payment currency.',
            'invalid' => 'Only registered currencies can be selected.',
            'forbidden' => 'You do not have permission to change the payment currency of this member.',
        ],
        'user_shipping_country' => [
            'required' => 'Please select a shipping country.',
            'invalid' => 'Only shippable countries can be selected.',
            'forbidden' => 'You do not have permission to change the shipping country of this member.',
        ],
        'language_currency' => [
            'base_locked_after_data' => 'The base currency cannot be changed once one or more products or orders have been registered.',
            'default_currency' => [
                'string' => 'Default currency must be a string.',
                'max' => 'Default currency cannot exceed 10 characters.',
            ],
            'currencies' => [
                'exchange_rate_managed' => ':currency is managed by :provider. Refresh the page.',
                'duplicate_code' => 'Duplicate currency code found.',
                'name_required' => 'Currency name must be entered in at least one language.',
                'code' => [
                    'required_with' => 'Currency code is required.',
                    'string' => 'Currency code must be a string.',
                    'regex' => 'Currency code must be in ISO 4217 format (3 uppercase letters, e.g. KRW).',
                ],
                'name' => [
                    'required_with' => 'Currency name is required.',
                    'array' => 'Currency name must be an array.',
                    'string' => 'Currency name must be a string.',
                    'max' => 'Currency name cannot exceed 100 characters.',
                ],
                'exchange_rate' => [
                    'numeric' => 'Exchange rate must be a number.',
                    'min' => 'Exchange rate must be at least 0.',
                ],
                'rounding_unit' => [
                    'string' => 'Rounding unit must be a string.',
                ],
                'rounding_method' => [
                    'string' => 'Rounding method must be a string.',
                    'in' => 'The rounding method must be one of: floor, round, ceil.',
                ],
                'decimal_places' => [
                    'integer' => 'Decimal places must be an integer.',
                    'min' => 'Decimal places must be at least 0.',
                    'max' => 'Decimal places cannot exceed 8.',
                ],
                'is_default' => [
                    'boolean' => 'Default currency option must be true or false.',
                ],
            ],
        ],
        'mileage' => [
            'currency_rules' => [
                'currency_code' => [
                    'required_with' => 'Currency code is required.',
                    'regex' => 'Currency code must be in ISO 4217 format (3 uppercase letters, e.g. KRW).',
                ],
                'point_value' => [
                    'numeric' => 'Value per point must be a number.',
                    'min' => 'Value per point must be greater than 0.',
                ],
                'max_use_value' => [
                    'integer' => 'Max usable amount must be an integer.',
                    'min' => 'Max usable amount must be 0 or greater.',
                    'max' => 'Max usable amount is too large (max 1 billion).',
                ],
                'earn_rounding_unit' => [
                    'in' => 'The earning rounding unit must be one of: 1, 10, 100.',
                ],
                'earn_rounding_method' => [
                    'in' => 'The earning rounding method must be one of: floor, round, ceil.',
                ],
            ],
        ],
        'seo' => [
            'meta_main_title' => [
                'string' => 'Main page title must be a string.',
                'max' => 'Main page title cannot exceed 500 characters.',
            ],
            'meta_main_description' => [
                'string' => 'Main page description must be a string.',
                'max' => 'Main page description cannot exceed 1000 characters.',
            ],
            'meta_category_title' => [
                'string' => 'Category page title must be a string.',
                'max' => 'Category page title cannot exceed 500 characters.',
            ],
            'meta_category_description' => [
                'string' => 'Category page description must be a string.',
                'max' => 'Category page description cannot exceed 1000 characters.',
            ],
            'meta_search_title' => [
                'string' => 'Search page title must be a string.',
                'max' => 'Search page title cannot exceed 500 characters.',
            ],
            'meta_search_description' => [
                'string' => 'Search page description must be a string.',
                'max' => 'Search page description cannot exceed 1000 characters.',
            ],
            'meta_product_title' => [
                'string' => 'Product page title must be a string.',
                'max' => 'Product page title cannot exceed 500 characters.',
            ],
            'meta_product_description' => [
                'string' => 'Product page description must be a string.',
                'max' => 'Product page description cannot exceed 1000 characters.',
            ],
            'seo_site_main' => [
                'boolean' => 'Main page SEO option must be true or false.',
            ],
            'seo_category' => [
                'boolean' => 'Category page SEO option must be true or false.',
            ],
            'seo_search_result' => [
                'boolean' => 'Search result page SEO option must be true or false.',
            ],
            'seo_product_detail' => [
                'boolean' => 'Product detail page SEO option must be true or false.',
            ],
            'meta_shop_index_title' => [
                'string' => 'Shop main page title must be a string.',
                'max' => 'Shop main page title cannot exceed 500 characters.',
            ],
            'meta_shop_index_description' => [
                'string' => 'Shop main page description must be a string.',
                'max' => 'Shop main page description cannot exceed 1000 characters.',
            ],
            'seo_shop_index' => [
                'boolean' => 'Shop main page SEO option must be true or false.',
            ],
            'seo_user_agents' => [
                'string' => 'SEO user agent must be a string.',
                'max' => 'SEO user agent cannot exceed 100 characters.',
            ],
        ],
        'banks' => [
            'code' => [
                'required_with' => 'Bank code is required.',
                'string' => 'Bank code must be a string.',
                'max' => 'Bank code cannot exceed 10 characters.',
            ],
            'name' => [
                'required_with' => 'Bank name is required.',
                'array' => 'Bank name must be a multilingual array.',
                'string' => 'Bank name must be a string.',
                'max' => 'Bank name cannot exceed 100 characters.',
            ],
        ],
        'order_settings' => [
            'auto_confirm_notice_days' => [
                'lt_days' => 'The notice days must be less than the days until confirmation.',
            ],
            'payment_methods' => [
                'at_least_one_active' => 'At least one payment method must be active.',
                'id' => [
                    'required_with' => 'Payment method ID is required.',
                    'string' => 'Payment method ID must be a string.',
                ],
                'sort_order' => [
                    'integer' => 'Payment method sort order must be an integer.',
                    'min' => 'Payment method sort order must be at least 1.',
                ],
                'is_active' => [
                    'boolean' => 'Payment method active status must be true or false.',
                ],
                'min_order_amount' => [
                    'integer' => 'Minimum order amount must be an integer.',
                    'min' => 'Minimum order amount must be at least 0.',
                ],
                'stock_deduction_timing' => [
                    'string' => 'Stock deduction timing must be a string.',
                    'in' => 'Stock deduction timing must be one of: order_placed, payment_complete, or none.',
                ],
                'pg_required_for_activation' => 'Select a PG provider to activate this payment method.',
            ],
            'bank_accounts' => [
                'at_least_one_active_default' => 'At least one bank account must be both active and set as default.',
                'dbank_requires_active_account' => 'To use bank transfer, at least one active bank account with an account number is required.',
                'bank_code' => [
                    'required_with' => 'Bank is required.',
                    'string' => 'Bank code must be a string.',
                ],
                'account_number' => [
                    'required_with' => 'Account number is required.',
                    'string' => 'Account number must be a string.',
                    'max' => 'Account number cannot exceed 50 characters.',
                ],
                'account_holder' => [
                    'required_with' => 'Account holder is required.',
                    'string' => 'Account holder must be a string.',
                    'max' => 'Account holder cannot exceed 100 characters.',
                ],
                'is_active' => [
                    'boolean' => 'Account active status must be true or false.',
                ],
                'is_default' => [
                    'boolean' => 'Default account option must be true or false.',
                ],
            ],
            'auto_cancel_expired' => [
                'boolean' => 'Auto cancel unpaid orders option must be true or false.',
            ],
            'auto_cancel_days' => [
                'required' => 'Please enter the auto cancel days.',
                'integer' => 'Auto cancel days must be an integer.',
                'min' => 'Auto cancel days must be at least 1.',
                'max' => 'Auto cancel days cannot exceed 30.',
            ],
            'pending_order_expire_minutes' => [
                'required' => 'Please enter the pending payment order expiry.',
                'integer' => 'Pending payment order expiry must be an integer.',
                'min' => 'Pending payment order expiry must be at least 0 (0 disables cleanup).',
                'max' => 'Pending payment order expiry cannot exceed 20160 minutes (14 days).',
            ],
            'cart_expiry_days' => [
                'integer' => 'Cart expiry days must be an integer.',
                'min' => 'Cart expiry days must be at least 1.',
                'max' => 'Cart expiry days cannot exceed 365.',
            ],
            'stock_restore_on_cancel' => [
                'boolean' => 'Restore stock on cancel option must be true or false.',
            ],
        ],
        'claim' => [
            'exchange_reasons' => [
                'duplicate_code' => 'Duplicate exchange reason code found.',
                'name_required' => 'Exchange reason name is required.',
                'code_swap' => 'Another exchange reason still uses this code. To swap codes, save one of them under a different code first.',
            ],
            'return_reasons' => [
                'duplicate_code' => 'Duplicate return reason code found.',
                'name_required' => 'Return reason name is required.',
                'code_swap' => 'Another return reason still uses this code. To swap codes, save one of them under a different code first.',
            ],
            'refund_reasons' => [
                'duplicate_code' => 'Duplicate refund reason code found.',
                'name_required' => 'Refund reason name is required.',
                'code_swap' => 'Another refund reason still uses this code. To swap codes, save one of them under a different code first.',
            ],
        ],
        'shipping' => [
            'default_country' => [
                'string' => 'Default country must be a string.',
                'max' => 'Default country must not exceed 10 characters.',
                'must_exist_in_countries' => 'Default country must exist in the available countries list.',
            ],
            'available_countries' => [
                'array' => 'Available countries must be an array.',
                'duplicate_code' => 'Duplicate country code found.',
                'name_required' => 'Country name must be provided in at least one language.',
                'code' => [
                    'required_with' => 'Country code is required.',
                    'string' => 'Country code must be a string.',
                    'max' => 'Country code must not exceed 10 characters.',
                ],
                'name' => [
                    'required_with' => 'Country name is required.',
                    'array' => 'Country name must be an array.',
                    'string' => 'Country name must be a string.',
                    'max' => 'Country name must not exceed 100 characters.',
                ],
                'is_active' => [
                    'boolean' => 'Country active status must be true or false.',
                ],
            ],
            'international_shipping_enabled' => [
                'boolean' => 'International shipping option must be true or false.',
            ],
            'remote_area_enabled' => [
                'boolean' => 'Remote area option must be true or false.',
            ],
            'remote_area_extra_fee' => [
                'integer' => 'Remote area extra fee must be an integer.',
                'min' => 'Remote area extra fee must be at least 0.',
            ],
            'island_extra_fee' => [
                'integer' => 'Island extra fee must be an integer.',
                'min' => 'Island extra fee must be at least 0.',
            ],
            'types' => [
                'duplicate_code' => 'Duplicate shipping type code found.',
                'code_swap' => 'Another shipping type still uses this code. To swap codes, save one of them under a different code first.',
                'name_required' => 'Shipping type name is required.',
                'code' => [
                    'required_with' => 'Shipping type code is required.',
                    'string' => 'Shipping type code must be a string.',
                    'max' => 'Shipping type code must not exceed 50 characters.',
                    'regex' => 'Shipping type code must contain only lowercase letters, numbers, hyphens, and underscores.',
                ],
                'name' => [
                    'required_with' => 'Shipping type name is required.',
                    'array' => 'Shipping type name must be a multilingual array.',
                ],
                'category' => [
                    'required_with' => 'Shipping type category is required.',
                    'in' => 'Shipping type category must be one of: domestic, international, other.',
                ],
                'is_active' => [
                    'boolean' => 'Shipping type active status must be true or false.',
                ],
            ],
            'carriers' => [
                'duplicate_code' => 'Duplicate carrier code found.',
                'code_swap' => 'Another carrier still uses this code. To swap codes, save one of them under a different code first.',
                'name_required' => 'Carrier name is required.',
                'code' => [
                    'required_with' => 'Carrier code is required.',
                    'string' => 'Carrier code must be a string.',
                    'max' => 'Carrier code must not exceed 50 characters.',
                    'regex' => 'Carrier code must contain only lowercase letters, numbers, hyphens, and underscores.',
                ],
                'name' => [
                    'required_with' => 'Carrier name is required.',
                    'array' => 'Carrier name must be a multilingual array.',
                    'string' => 'Carrier name must be a string.',
                    'max' => 'Carrier name must not exceed 100 characters.',
                ],
                'name_ko' => [
                    'required_with' => 'Carrier name (Korean) is required.',
                    'string' => 'Carrier name (Korean) must be a string.',
                    'max' => 'Carrier name (Korean) must not exceed 100 characters.',
                ],
                'type' => [
                    'required_with' => 'Carrier type is required.',
                    'in' => 'Carrier type must be either domestic or international.',
                ],
                'tracking_url' => [
                    'string' => 'Tracking URL must be a string.',
                    'max' => 'Tracking URL must not exceed 500 characters.',
                ],
                'is_active' => [
                    'boolean' => 'Carrier active status must be true or false.',
                ],
            ],
        ],
    ],

    // Claim (exchange/return) request validation messages
    'claims' => [
        'items' => [
            'required' => 'Please select the items to request.',
            'array' => 'Items must be an array.',
            'max' => 'You can request up to :max items at a time.',
            'order_option_id_required' => 'Please specify the order item to request.',
            'quantity_required' => 'Please enter the requested quantity.',
            'quantity_min' => 'The requested quantity must be at least 1.',
            'new_product_option_id_integer' => 'The exchange option ID must be a number.',
            'custom_options_array' => 'Custom option inputs must be an array.',
            'id_integer' => 'The claim item row ID must be a number.',
            'not_in_claim' => 'The request contains an item that does not belong to this claim.',
            'entry_object' => 'Each claim item must be an object of the form {id, quantity}.',
            'duplicate_id' => 'The same item was listed twice. Send each item on a single row.',
            'not_in_order' => 'The request contains an item that does not belong to this order.',
            'prohibited_with_refund' => 'The refund-request context and the selected-item context cannot be used together. Send only one of them.',
        ],
        // Admin amount updates (D18)
        'amounts' => [
            'numeric' => 'The amount must be a number.',
            'min' => 'The amount must be at least 0.',
            'prohibited' => 'The request contains a field that cannot be modified for this claim type.',
        ],
        'refund_method' => [
            'in' => 'The selected refund method is not available.',
        ],
        'pg_result_resolution' => [
            'in' => 'Choose either "Record only" or "Refund again" for the unknown result.',
        ],
        // Completion modal preview (D26)
        'preview_claims' => [
            'required' => 'Select the claims to preview.',
            'array' => 'The claims list must be an array.',
            'max' => 'You can preview up to :max claims at once.',
            'id_required' => 'Specify the claim ID.',
            'id_integer' => 'The claim ID must be a number.',
        ],
        'reason_code' => [
            'required' => 'Please select a reason.',
            'exists' => 'The selected reason is unavailable.',
        ],
        'reason_detail' => [
            'max' => 'The detailed reason may not be longer than :max characters.',
        ],
        'charge_method' => [
            'in' => 'The selected charge method is unavailable.',
        ],
        'redelivery_address' => [
            'array' => 'The redelivery address must be an object of address fields.',
            'country_code_size' => 'The redelivery country code must be 2 characters.',
            'country_code_unchanged' => 'The exchange redelivery address must be in the same country as the order shipping address. (International exchange is not supported.)',
            'changed_by_user_boolean' => 'The redelivery edited flag must be true or false.',
        ],
        'type' => [
            'required' => 'Please specify the claim type.',
            'in' => 'Unsupported claim type.',
        ],
        // The rule owns the limit — the wording carries no number.
        // Borrowing the order-list wording announced a different cap (100) than the rule enforces (50).
        'per_page' => [
            'integer' => 'Items per page must be an integer.',
            'min' => 'Items per page must be at least :min.',
            'max' => 'Items per page cannot exceed :max.',
        ],
        'page' => [
            'integer' => 'Page number must be an integer.',
            'min' => 'Page number must be at least :min.',
            'max' => 'Page number cannot exceed :max.',
        ],
        'status' => [
            'in' => 'That status does not exist for the selected claim type.',
        ],
        'payment_method' => [
            'in' => 'The selected payment method cannot be used for claim charges.',
        ],
        'image_ids' => [
            'array' => 'The attached image list must be an array.',
            'max' => 'You can specify up to :max image at once.|You can specify up to :max images at once.',
            'integer' => 'The attached image ID must be a number.',
        ],
        'refund_bank' => [
            'array' => 'The refund account must be an object with bank, account number and holder.',
            'incomplete' => 'Please enter the bank, account number and account holder together.',
            'masked' => 'A masked account number or holder cannot be saved. Please enter the refund account again.',
        ],
        'image' => [
            'required' => 'Please select an image to attach.',
            'file' => 'The file is not valid.',
            'image' => 'Only image files can be attached.',
            'mimes' => 'Supported image formats: jpeg, png, jpg, gif, webp',
            'max' => 'The image size must be :maxKB or less.',
        ],
        'callback' => [
            'required' => 'Payment approval information is missing.',
            'array' => 'The payment approval information format is invalid.',
        ],
        // Admin claim API (list filters, transitions, tracking)
        'statuses' => [
            'array' => 'The status filter must be an array.',
        ],
        'search_field' => [
            'in' => 'Unsupported search field.',
        ],
        'search_keyword' => [
            'max' => 'The search keyword may not be longer than :max characters.',
        ],
        'fault_types' => [
            'array' => 'The fault type filter must be an array.',
            'prohibited' => 'The fault type filter cannot be used for this claim type.',
            'in' => 'Unsupported fault type.',
        ],
        'charge_methods' => [
            'array' => 'The charge method filter must be an array.',
            'prohibited' => 'The charge method filter cannot be used for this claim type.',
            'in' => 'Unsupported charge method.',
        ],
        'requester_type' => [
            'in' => 'The requester type must be member or guest.',
        ],
        'min_amount' => [
            'numeric' => 'The minimum amount must be a number.',
        ],
        'max_amount' => [
            'numeric' => 'The maximum amount must be a number.',
            'gte' => 'The maximum amount must be greater than or equal to the minimum amount.',
        ],
        'currency_code' => [
            'in' => 'That currency has never been used.',
        ],
        'charge_payment_methods' => [
            'array' => 'The charge payment method filter must be an array.',
            'prohibited' => 'The charge payment method filter cannot be used for this claim type.',
            'in' => 'That charge payment method has never been used.',
        ],
        'admin_status' => [
            'required' => 'Please select a status to assign.',
            'in' => 'That status cannot be assigned for this claim type.',
        ],
        'reject_reason' => [
            'required' => 'Please enter a reject reason. It is shown to the buyer as is.',
            'max' => 'The reject reason may not be longer than :max characters.',
        ],
        'admin_memo' => [
            'max' => 'The admin memo may not be longer than :max characters.',
        ],
        'ids' => [
            'required' => 'Please select the claims to process.',
            'array' => 'The claim ID list must be an array.',
            'min' => 'Please select at least one claim.',
            'max' => 'You can process up to :max claims at a time.',
            'integer' => 'The claim ID must be a number.',
        ],
        'completion' => [
            'required_if' => 'Completion requires the completion options (stock restore and refund request).',
            'array' => 'The completion options must be an object.',
            'restore_stock_by_item_array' => 'The stock restore selection must be a per-item map.',
            'restore_stock_by_item_boolean' => 'The stock restore selection value must be true or false.',
            'create_refund_request_required' => 'Please choose whether to create a refund request.',
            'create_refund_request_boolean' => 'The refund request flag must be true or false.',
        ],
        'tracking' => [
            'carrier_id_required' => 'Select a carrier to move this to collecting or shipping.',
            'tracking_number_required' => 'Enter a tracking number to move this to collecting or shipping.',
            'per_claim_required' => 'Enter a carrier and tracking number for each selected request to move them to collecting or shipping.',
            'carrier_id_integer' => 'The carrier ID must be a number.',
            'carrier_id_exists' => 'The carrier is not registered.',
            'tracking_number_max' => 'The tracking number may not be longer than :max characters.',
            'direction_required' => 'Select the tracking direction (collection or redelivery).',
            'direction_in' => 'The tracking direction must be collection or redelivery.',
            'deliver_carrier_required' => 'The carrier of the tracking number to mark as arrived is missing.',
            'deliver_tracking_required' => 'The tracking number to mark as arrived is missing.',
        ],
        'withdraw_reason' => [
            'required' => 'Enter the reason for withdrawing.',
            'max' => 'The withdrawal reason may not exceed 2000 characters.',
        ],
        'request_source' => [
            'in' => 'The request source must be seller or customer.',
            'prohibited' => 'The cancellation list cannot be filtered by request source.',
        ],
        'collection_overdue' => [
            'prohibited' => 'The overdue collection filter is available only on the exchange list.',
        ],
        'pending_refund' => [
            'prohibited' => 'The pending refund filter is available only on the exchange and return lists.',
        ],
        'exchange_mode' => [
            'required' => 'Select the exchange mode.',
            'in' => 'The exchange mode must be standard or advance.',
        ],
        'unreturned' => [
            'array' => 'The not-returned completion instruction is malformed.',
            'reason_string' => 'The not-returned reason must be text.',
            'reason_max' => 'The not-returned reason may not be longer than :max characters.',
        ],
    ],

    // User address validation messages
    'user_address' => [
        'name_required' => 'Address label is required.',
        'name_string' => 'Address label must be a string.',
        'recipient_name_required' => 'Recipient name is required.',
        'recipient_name_string' => 'Recipient name must be a string.',
        'recipient_phone_required' => 'Recipient phone is required.',
        'recipient_phone_string' => 'Recipient phone must be a string.',
        'zipcode_required' => 'Zip code is required.',
        'address_required' => 'Address is required.',
        'address_line_1_required' => 'Address Line 1 is required.',
        'intl_city_required' => 'City is required for international addresses.',
        'intl_postal_code_required' => 'Postal code is required for international addresses.',
    ],

    // Review image upload validation
    'review_image' => [
        'image_required' => 'Please select an image.',
        'image_file' => 'Invalid file format.',
        'image_image' => 'Only image files can be uploaded.',
        'image_max' => 'Image size cannot exceed :maxMB.',
    ],

    // Mileage manual grant/deduct + settings validation
    'mileage' => [
        'user_required' => 'Please select a target member.',
        'amount_min' => 'The amount must be at least 1 point.',
        'action_invalid' => 'Only grant or deduct is allowed.',
        'user_withdrawn' => 'Mileage cannot be granted to a withdrawn member.',
        'expires_at_invalid' => 'The expiry must be a valid date.',
        'expires_at_past' => 'The expiry date has already passed. Choose today or a later date.',
        'duplicate_currency' => 'Duplicate currency code.',
        'first_must_be_default' => 'The first currency must be the default currency (:currency).',
        'currency_not_registered' => 'Currency (:currency) is not registered. Please add it in Language/Currency settings first.',
        'earn_rate_required_when_enabled' => 'The default earn rate must be greater than 0 to use mileage.',
    ],

    // Product option batch fetch validation
    'options_list' => [
        'product_ids' => [
            'required' => 'Please select the products to look up.',
            'array' => 'The product ID list must be an array.',
            'min' => 'Please specify at least one product.',
            'max' => 'You can look up at most :max products at a time.',
            'integer' => 'Product ID must be a number.',
            'item_min' => 'Product ID must be at least 1.',
        ],
    ],
    // 개인정보 보유기간 설정 필드 라벨 — StoreEcommerceSettingsRequest::attributes() 가 키별로 읽는다
    'privacy_retention_attributes' => [
        'section' => 'Privacy Retention Settings',
        'enabled' => 'Automatic Order Privacy Retention Processing',
        'retention_years' => 'Order Personal Information Retention Period',
        'mode' => 'Expired Order Processing Mode',
    ],
    // 요청 필드 라벨 — 클레임·주문 목록·배송정책·주문서 FormRequest 의 attributes() 가 키별로 읽는다
    'request_attributes' => [
        'user_grade_ids' => 'member grade',
        'user_grade_id' => 'member grade',
        'auto_confirm_days' => 'auto confirm days',
        'auto_coupon_opt_outs' => 'opted-out auto coupons',
        'auto_coupon_opt_out' => 'opted-out auto coupon',
        'claim_type' => 'claim type',
        'items' => 'items',
        'claim_item' => 'claim item',
        'order_option' => 'order item',
        'quantity' => 'quantity',
        'cancel_quantity' => 'cancel quantity',
        'new_product_option' => 'exchange option',
        'custom_options' => 'custom options',
        'reason_code' => 'reason',
        'reason_detail' => 'reason details',
        'reject_reason' => 'rejection reason',
        'review_reject_reason' => 'rejection reason',
        'desired_delivery_date' => 'preferred delivery date',
        'withdraw_reason' => 'withdrawal reason',
        'admin_memo' => 'admin memo',
        'charge_method' => 'charge method',
        'payment_method' => 'payment method',
        'refund_priority' => 'refund priority',
        'refund_bank' => 'refund account',
        'refund_bank_code' => 'refund bank',
        'refund_bank_account' => 'refund account number',
        'refund_bank_holder' => 'account holder',
        'image_ids' => 'attached images',
        'image_id' => 'attached image',
        'add_image_ids' => 'images to add',
        'remove_image_ids' => 'images to remove',
        'image' => 'image',
        'redelivery_address' => 'redelivery address',
        'redelivery_recipient_name' => 'recipient name',
        'redelivery_phone' => 'recipient phone',
        'redelivery_zipcode' => 'zip code',
        'redelivery_address1' => 'address',
        'redelivery_address2' => 'address details',
        'redelivery_city' => 'city',
        'redelivery_state' => 'state / province',
        'redelivery_country_code' => 'shipping country',
        'redelivery_changed_by_user' => 'address changed',
        'full_cancel' => 'full cancellation',
        'auto_advance' => 'auto advance',
        'claim_id' => 'claim',
        'trackings' => 'tracking entries',
        'tracking' => 'tracking entry',
        'carrier' => 'carrier',
        'tracking_number' => 'tracking number',
        'tracking_direction' => 'tracking direction',
        'refund_id' => 'refund',
        'claims' => 'claims to complete',
        'completion_item_ids' => 'items to complete',
        'completion_item_id' => 'item to complete',
        'restore_stock_by_item' => 'restock by item',
        'restore_stock_item' => 'restock',
        'unreturned_item_ids' => 'unreturned items',
        'unreturned_item_id' => 'unreturned item',
        'create_refund_request' => 'file refund request',
        'statuses' => 'statuses',
        'status_item' => 'status',
        'date_from' => 'start date',
        'date_to' => 'end date',
        'search_field' => 'search field',
        'search_keyword' => 'search keyword',
        'fault_types' => 'fault types',
        'fault_type' => 'fault type',
        'charge_methods' => 'charge methods',
        'requester_type' => 'requester type',
        'claim_requester_uuid' => 'requesting member',
        'request_source' => 'request source',
        'collection_overdue' => 'collection overdue',
        'pending_refund' => 'pending refund',
        'min_amount' => 'minimum amount',
        'max_amount' => 'maximum amount',
        'currency_code' => 'currency',
        'charge_payment_methods' => 'additional payment methods',
        'charge_payment_method' => 'additional payment method',
        'sort_order' => 'sort order',
        'refund_amount' => 'refund amount',
        'refund_points_amount' => 'refund mileage',
        'refund_method' => 'refund method',
        'force_without_refund_bank' => 'proceed without refund account',
        'pg_result_resolution' => 'unknown result handling',
        'claim_shipping_fee' => 'claim shipping fee',
        'exchange_mode' => 'exchange mode',
        'claim_addresses' => 'return and exchange addresses',
        'country_settings' => 'country settings',
        'country_code' => 'country',
        'claim_fee_mode' => 'return and exchange shipping fee mode',
        'return_fixed_fee' => 'fixed return shipping fee',
        'exchange_fixed_fee' => 'fixed exchange shipping fee',
        'save_shipping_address' => 'shipping address to save',
        'payment_callback' => 'payment approval response',
        'claim_number' => 'claim number',
        'claim_presence' => 'claim presence',
        'claim_exchange_statuses' => 'exchange statuses',
        'claim_exchange_status' => 'exchange status',
        'claim_return_statuses' => 'return statuses',
        'claim_return_status' => 'return status',
        'claim_refund_statuses' => 'refund statuses',
        'claim_refund_status' => 'refund status',
        'claim_cancel_types' => 'cancel types',
        'claim_cancel_type' => 'cancel type',
        'claim_requested_from' => 'claim request start date',
        'claim_requested_to' => 'claim request end date',
        'claim_ids' => 'target claims',
        'claim_status' => 'new status',
        'approve_on_receipt' => 'approve on receipt',
        'completion' => 'completion options',
        'unreturned_reasons' => 'unreturned reasons',
    ],
    // 클레임 정책 설정 필드 라벨 — StoreEcommerceSettingsRequest::attributes() 가 키별로 읽는다
    'claim_settings_attributes' => [
        'cancellable_statuses' => 'cancellable order statuses',
        'exchange_requestable_statuses' => 'exchange requestable statuses',
        'return_requestable_statuses' => 'return requestable statuses',
        'instant_cancel_statuses' => 'auto-advance statuses',
        'refund_request_statuses' => 'refund request statuses',
        'allowed_charge_methods' => 'allowed charge methods',
        'charge_payment_methods' => 'additional payment methods',
        'auto_approve_zero_charge' => 'auto-approve zero charge',
        'auto_approve_after_payment' => 'auto-approve after payment',
        'auto_approve_refund_request' => 'auto-approve refund request',
        'auto_approve_refund_statuses' => 'auto-approval target statuses',
        'auto_approve_refund_payment_methods' => 'payment methods eligible for automatic refunds',
        'auto_approve_refund_payment_methods_decided' => 'automatic refund payment methods decided',
        'max_images' => 'maximum attachments',
        'image_max_size_kb' => 'maximum image size (KB)',
        'request_period_days' => 'request period (days)',
        'advance_exchange_enabled' => 'use advance exchange',
        'advance_exchange_collection_due_days' => 'return deadline for the original (days)',
        'complete_defaults' => 'completion defaults',
        'complete_defaults_create_refund_request' => 'completion default - file refund request',
        'complete_defaults_restore_stock' => 'completion default - restore stock',
    ],

    // Identity policy tab validation messages
    'identity_policy' => [
        'target_not_owned' => 'Ecommerce identity policies can only target ecommerce points. Hook and custom scopes must start with "sirsoft-ecommerce.", and the route scope must start with "api.modules.sirsoft-ecommerce.".',
        'nothing_to_update' => 'There is nothing to update.',
    ],
    // 내보내기
    'export' => [
        'type_invalid' => 'Unsupported export type.',
        'format_invalid' => 'Unsupported file format.',
        'fields_required' => 'Select at least one field to export.',
        'fields_unknown' => 'Some fields cannot be selected. Refresh the page and select again.',
        'screen_column_unknown' => 'Unknown list column.',
        'period_required' => 'Select a period.',
        'period_custom_required' => 'Enter both a start and an end date.',
        'period_date_format' => 'Enter dates as YYYY-MM-DD.',
        'period_order' => 'The end date cannot be before the start date.',
        'period_too_long' => 'The period can be at most one year.',
        'selected_required' => 'Select the items to export in the list.',
        'selected_too_many' => 'You can export up to :max selected items.',
        'locale_invalid' => 'Unsupported language.',
        'reason_required' => 'Enter a reason to export fields containing personal data.',
        'reason_too_long' => 'The reason may not exceed 500 characters.',
        'idempotency_key_invalid' => 'Invalid request key. Refresh the page and try again.',
        'too_many_pending' => 'You already have :count exports in progress. Try again after they finish.',
        'ids_required' => 'Select the jobs to delete.',
        'ids_too_many' => 'You can delete up to 100 jobs at once.',
        'status_invalid' => 'Unknown status.',
        'personal_filter_invalid' => 'Invalid personal data filter.',
    ],
    'export_attributes' => [
        'token' => 'Download token',
        'type' => 'Export type',
        'format' => 'File format',
        'column_mode' => 'Column mode',
        'screen_columns' => 'List columns',
        'fields' => 'Fields',
        'row_unit' => 'Row unit',
        'scope' => 'Scope',
        'filters' => 'Search conditions',
        'selected_ids' => 'Selected items',
        'period' => 'Period',
        'period_mode' => 'Period mode',
        'date_type' => 'Date type',
        'start_date' => 'Start date',
        'end_date' => 'End date',
        'locale_mode' => 'Language mode',
        'locale' => 'Language',
        'include_totals' => 'Totals row',
        'reason' => 'Download reason',
        'search_field' => 'Search field',
        'search_keyword' => 'Search keyword',
        'statuses' => 'Status',
        'types' => 'Job type',
        'personal' => 'Personal data',
        'mine' => 'My requests only',
        'requester_uuid' => 'Requester',
        'sort_by' => 'Sort by',
        'sort_order' => 'Sort order',
        'per_page' => 'Per page',
        'page' => 'Page',
        'ids' => 'Jobs to delete',
    ],
    'personal_payment' => [
        'setting_methods_required' => 'Select at least one payment method for personal payments.',
        'member_required' => 'Select a member.',
        'expires_at_invalid' => 'The due date format is invalid.',
        'expires_at_past' => 'The due date must be in the future.',
        'expires_at_too_far' => 'Set the due date within one year.',
        'expires_at_extend_limit' => 'You can extend the due date up to :days days from today.',
        'mileage_earn_exceeds_amount' => 'Mileage to earn cannot exceed the payment amount.',
        'channels_required' => 'Choose at least one channel.',
        'setting_method_invalid' => 'This payment method cannot be used for personal payments. (:method)',
        'attributes' => [
            'recipient_type' => 'recipient type',
            'user_uuid' => 'member',
            'recipient_name' => 'recipient name',
            'recipient_phone' => 'mobile',
            'recipient_email' => 'email',
            'title' => 'title',
            'content' => 'description',
            'amount' => 'amount',
            'tax_type' => 'tax type',
            'expires_at' => 'due date',
            'allowed_payment_methods' => 'payment methods',
            'order_number' => 'original order',
            'admin_memo' => 'admin memo',
            'mileage_earn_amount' => 'mileage to earn',
            'payment_numbers' => 'selected personal payments',
            'channels' => 'channels',
            'payment_method' => 'payment method',
            'expected_amount' => 'payment amount',
            'mileage_amount' => 'mileage to use',
            'depositor_name' => 'depositor name',
            'mileage_restore_amount' => 'mileage part',
            'reason' => 'refund reason',
            'identifier' => 'identifier',
            'identifier_type' => 'identifier type',
            'receipt_type' => 'cash receipt type',
            'cash_receipt' => 'cash receipt',
            'bank_account' => 'deposit account',
            'is_updated' => 'updated notice',
            'method' => 'refund method',
            'refund_bank_name' => 'refund bank',
            'refund_bank_account' => 'refund account number',
            'refund_bank_holder' => 'refund account holder',
            'confirm_transferred' => 'transfer confirmation',
            'status' => 'status',
            'date_type' => 'date type',
            'start_date' => 'start date',
            'end_date' => 'end date',
            'min_amount' => 'minimum amount',
            'max_amount' => 'maximum amount',
            'search_field' => 'search field',
            'search_keyword' => 'search keyword',
            'order_link' => 'order link',
            'sort' => 'sort',
            'sort_order' => 'sort order',
            'preview' => 'preview',
            'expected_updated_at' => 'last-known update time',
            'copy' => 'personal payment to copy',
            'payment_number' => 'personal payment number',
            'close_code' => 'window close code',
        ],
    ],
    'time_sale' => [
        'quota_required' => 'Enter the limited quantity.',
        'grade_amount_required' => 'Enter the discount amount.',
        'grade_rate_required' => 'Enter the discount rate.',
        'product_value_required' => 'Enter the value that matches the product discount type (sale price, rate or fixed).',
    ],
    'member_grade' => [
        'shipping_threshold_required' => 'Enter the free shipping threshold.',
        'invite_only_signup' => 'An invite-only grade cannot be the sign-up grade.',
        'condition_required' => 'Turn on at least one condition for a grade that is not invite-only.',
        'discount_rule_rate_max' => 'The standing discount rate must not exceed 100%.',
    ],
];
