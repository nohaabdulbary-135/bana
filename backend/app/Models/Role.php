<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A staff role: a named set of permissions the company edits from the admin panel (SRS §4).
 */
#[Fillable(['key', 'name', 'permissions', 'is_super', 'is_branch_scoped'])]
class Role extends Model
{
    /** Every permission the panel knows, grouped by what it opens. New areas add their key here. */
    public const PERMISSIONS = [
        'catalog.manage' => 'الكتالوج: الماركات والفئات والمنتجات والعدسات',
        'stock.manage' => 'المخزون: الكميات حسب الفرع',
        'orders.manage' => 'الطلبات: تأكيد التوفر والتجهيز والتسليم (فرع الموظف فقط إن كان مقيّدًا)',
        'prescriptions.review' => 'الوصفات: مراجعة الوصفات المسندة إليه فقط (اطلاع مسجَّل)',
        'prescriptions.review_all' => 'الوصفات: مراجعة كل الوصفات وإسنادها (اطلاع مسجَّل)',
        'chat.reply' => 'المحادثات: الرد على المحادثات المسندة إليه فقط (اطلاع مسجَّل)',
        'chat.reply_all' => 'المحادثات: كل المحادثات وإسنادها (اطلاع مسجَّل)',
        'audit.view' => 'سجل التدقيق: من اطّلع على البيانات الطبية',
        'imports.manage' => 'استيراد Excel وسجل الاستيراد',
        'settings.manage' => 'الإعدادات: الفروع والعملات',
        'coupons.manage' => 'الكوبونات: إنشاؤها وإيقافها',
        'discounts.manage' => 'التخفيضات: خصم بالنسبة على المنتجات',
        'broadcasts.send' => 'إرسال إشعارات العروض للعملاء',
        'reports.view' => 'التقارير: المبيعات والفروع والمنتجات (فرع الموظف فقط إن كان مقيّدًا)',
        'customers.view' => 'العملاء: عرض بياناتهم وعناوينهم (قراءة فقط)',
        'users.manage' => 'المستخدمون والأدوار',
    ];

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function grants(string $permission): bool
    {
        return $this->is_super || in_array($permission, $this->permissions ?? [], true);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['permissions' => 'array', 'is_super' => 'boolean', 'is_branch_scoped' => 'boolean'];
    }
}
