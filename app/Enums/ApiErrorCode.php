<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * LSA 产品 API 稳定错误码。
 *
 * 错误码为对外稳定契约，message 仅作可读提示，不应被产品代码用于分支判断。
 */
enum ApiErrorCode: string
{
    case INVALID_ARGUMENT = 'INVALID_ARGUMENT';
    case UNAUTHENTICATED = 'UNAUTHENTICATED';
    case CREDENTIAL_EXPIRED = 'CREDENTIAL_EXPIRED';
    case CREDENTIAL_REVOKED = 'CREDENTIAL_REVOKED';
    case PERMISSION_DENIED = 'PERMISSION_DENIED';
    case PRODUCT_DISABLED = 'PRODUCT_DISABLED';
    case TENANT_NOT_FOUND = 'TENANT_NOT_FOUND';
    case TENANT_PRODUCT_MISMATCH = 'TENANT_PRODUCT_MISMATCH';
    case USER_MAPPING_NOT_FOUND = 'USER_MAPPING_NOT_FOUND';
    case SUBSCRIPTION_NOT_FOUND = 'SUBSCRIPTION_NOT_FOUND';
    case SUBSCRIPTION_INACTIVE = 'SUBSCRIPTION_INACTIVE';
    case ENTITLEMENT_DENIED = 'ENTITLEMENT_DENIED';
    case WALLET_NOT_FOUND = 'WALLET_NOT_FOUND';
    case WALLET_DISABLED = 'WALLET_DISABLED';
    case INSUFFICIENT_CREDITS = 'INSUFFICIENT_CREDITS';
    case RESERVATION_NOT_FOUND = 'RESERVATION_NOT_FOUND';
    case RESERVATION_EXPIRED = 'RESERVATION_EXPIRED';
    case RESERVATION_ALREADY_SETTLED = 'RESERVATION_ALREADY_SETTLED';
    case RESERVATION_INSUFFICIENT = 'RESERVATION_INSUFFICIENT';
    case RESERVATION_TOPUP_LIMIT_EXCEEDED = 'RESERVATION_TOPUP_LIMIT_EXCEEDED';
    case SETTLEMENT_NOT_FOUND = 'SETTLEMENT_NOT_FOUND';
    case CREDIT_LOT_EXPIRED = 'CREDIT_LOT_EXPIRED';
    case CREDIT_LOT_NOT_FOUND = 'CREDIT_LOT_NOT_FOUND';
    case USAGE_EVENT_DUPLICATE = 'USAGE_EVENT_DUPLICATE';
    case MODEL_NOT_CONFIGURED = 'MODEL_NOT_CONFIGURED';
    case PRICING_RULE_NOT_FOUND = 'PRICING_RULE_NOT_FOUND';
    case IDEMPOTENCY_CONFLICT = 'IDEMPOTENCY_CONFLICT';
    case ORDER_NOT_FOUND = 'ORDER_NOT_FOUND';
    case ORDER_NOT_PAYABLE = 'ORDER_NOT_PAYABLE';
    case REFUND_NOT_ALLOWED = 'REFUND_NOT_ALLOWED';
    case RATE_LIMITED = 'RATE_LIMITED';
    case INTERNAL_ERROR = 'INTERNAL_ERROR';
    case SERVICE_UNAVAILABLE = 'SERVICE_UNAVAILABLE';

    /**
     * 默认 HTTP 状态码。
     */
    public function status(): int
    {
        return match ($this) {
            self::UNAUTHENTICATED,
            self::CREDENTIAL_EXPIRED,
            self::CREDENTIAL_REVOKED => 401,

            self::PERMISSION_DENIED,
            self::PRODUCT_DISABLED,
            self::TENANT_PRODUCT_MISMATCH,
            self::SUBSCRIPTION_INACTIVE,
            self::ENTITLEMENT_DENIED,
            self::WALLET_DISABLED => 403,

            self::TENANT_NOT_FOUND,
            self::USER_MAPPING_NOT_FOUND,
            self::SUBSCRIPTION_NOT_FOUND,
            self::WALLET_NOT_FOUND,
            self::RESERVATION_NOT_FOUND,
            self::SETTLEMENT_NOT_FOUND,
            self::CREDIT_LOT_NOT_FOUND,
            self::ORDER_NOT_FOUND => 404,

            self::RESERVATION_EXPIRED,
            self::RESERVATION_ALREADY_SETTLED,
            self::RESERVATION_INSUFFICIENT,
            self::RESERVATION_TOPUP_LIMIT_EXCEEDED,
            self::CREDIT_LOT_EXPIRED,
            self::USAGE_EVENT_DUPLICATE,
            self::IDEMPOTENCY_CONFLICT,
            self::ORDER_NOT_PAYABLE,
            self::REFUND_NOT_ALLOWED => 409,

            self::INVALID_ARGUMENT,
            self::INSUFFICIENT_CREDITS,
            self::MODEL_NOT_CONFIGURED,
            self::PRICING_RULE_NOT_FOUND => 422,

            self::RATE_LIMITED => 429,

            self::SERVICE_UNAVAILABLE => 503,

            default => 500,
        };
    }

    /**
     * 默认可读提示。
     */
    public function message(): string
    {
        return match ($this) {
            self::INVALID_ARGUMENT => '参数格式或取值错误',
            self::UNAUTHENTICATED => '未认证或签名错误',
            self::CREDENTIAL_EXPIRED => '产品凭证已过期',
            self::CREDENTIAL_REVOKED => '产品凭证已吊销',
            self::PERMISSION_DENIED => '缺少接口权限',
            self::PRODUCT_DISABLED => '产品已停用',
            self::TENANT_NOT_FOUND => '租户映射不存在',
            self::TENANT_PRODUCT_MISMATCH => '租户不属于当前产品',
            self::USER_MAPPING_NOT_FOUND => '用户映射不存在',
            self::SUBSCRIPTION_NOT_FOUND => '订阅不存在',
            self::SUBSCRIPTION_INACTIVE => '订阅不可用',
            self::ENTITLEMENT_DENIED => '无对应权益',
            self::WALLET_NOT_FOUND => '钱包不存在',
            self::WALLET_DISABLED => '钱包被冻结或停用',
            self::INSUFFICIENT_CREDITS => '可用积分不足',
            self::RESERVATION_NOT_FOUND => '预扣记录不存在',
            self::RESERVATION_EXPIRED => '预扣已过期',
            self::RESERVATION_ALREADY_SETTLED => '预扣已结算',
            self::RESERVATION_INSUFFICIENT => '冻结额度不足以覆盖实际费用',
            self::RESERVATION_TOPUP_LIMIT_EXCEEDED => '超出补充预扣上限或次数',
            self::SETTLEMENT_NOT_FOUND => '结算记录不存在',
            self::CREDIT_LOT_EXPIRED => '积分批次已过期',
            self::CREDIT_LOT_NOT_FOUND => '积分批次不存在',
            self::USAGE_EVENT_DUPLICATE => '用量事件重复且内容不一致',
            self::MODEL_NOT_CONFIGURED => '模型未配置计价',
            self::PRICING_RULE_NOT_FOUND => '找不到有效积分规则',
            self::IDEMPOTENCY_CONFLICT => '幂等键对应不同请求内容',
            self::ORDER_NOT_FOUND => '订单不存在',
            self::ORDER_NOT_PAYABLE => '订单当前不可支付',
            self::REFUND_NOT_ALLOWED => '当前订单不允许退款',
            self::RATE_LIMITED => '请求过于频繁',
            self::INTERNAL_ERROR => 'LSA 内部错误',
            self::SERVICE_UNAVAILABLE => '服务暂时不可用',
        };
    }
}
