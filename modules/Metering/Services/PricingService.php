<?php

declare(strict_types=1);

namespace Modules\Metering\Services;

use App\Enums\ApiErrorCode;
use App\Exceptions\ApiException;
use Carbon\CarbonInterface;
use Modules\Metering\Enums\BillingMode;
use Modules\Metering\Enums\BillingUnit;
use Modules\Metering\Enums\RoundingMode;
use Modules\Metering\Enums\UsageEventStatus;
use Modules\Metering\Models\AiModel;
use Modules\Metering\Models\CreditPricingRule;
use Modules\Metering\Models\ModelPricingVersion;
use Modules\Metering\Models\UsageEvent;

/**
 * 计价：解析模型、成本价格版本与产品积分规则，并计算单条用量。
 *
 * 成本使用 DECIMAL 字符串 + BCMath，积分使用整数，禁止浮点运算。
 */
class PricingService
{
    /**
     * 按模型编码解析 LSA 模型目录。
     */
    public function resolveModel(string $modelCode): AiModel
    {
        $model = AiModel::query()
            ->with('provider')
            ->where('model_code', $modelCode)
            ->where('status', 1)
            ->orderBy('id')
            ->first();

        if ($model === null) {
            throw ApiException::make(ApiErrorCode::MODEL_NOT_CONFIGURED, '模型未在 LSA 模型目录中配置');
        }

        return $model;
    }

    /**
     * 解析指定时间点生效的模型成本价格版本。
     */
    public function resolvePrice(AiModel $model, CarbonInterface $at): ModelPricingVersion
    {
        $price = ModelPricingVersion::query()
            ->where('model_id', $model->ulid)
            ->where('status', 1)
            ->where(fn ($query) => $query->whereNull('effective_from')->orWhere('effective_from', '<=', $at))
            ->where(fn ($query) => $query->whereNull('effective_until')->orWhere('effective_until', '>', $at))
            ->orderByDesc('version')
            ->first();

        if ($price === null) {
            throw ApiException::make(ApiErrorCode::MODEL_NOT_CONFIGURED, '模型在该时间点没有生效的成本价格版本');
        }

        return $price;
    }

    /**
     * 解析产品在该时间点生效的积分换算规则。
     */
    public function resolveRule(
        string $productId,
        string $modelId,
        ?string $featureCode,
        CarbonInterface $at,
    ): CreditPricingRule {
        $rule = CreditPricingRule::query()
            ->where('product_id', $productId)
            ->where('model_id', $modelId)
            ->where('feature_code', $featureCode)
            ->where('status', 1)
            ->where(fn ($query) => $query->whereNull('effective_from')->orWhere('effective_from', '<=', $at))
            ->where(fn ($query) => $query->whereNull('effective_until')->orWhere('effective_until', '>', $at))
            ->orderByDesc('version')
            ->first();

        if ($rule === null) {
            throw ApiException::make(ApiErrorCode::PRICING_RULE_NOT_FOUND);
        }

        return $rule;
    }

    /**
     * 计算单条用量事件的成本与积分。
     *
     * @return array{model: AiModel, price: ModelPricingVersion, rule: CreditPricingRule, credits: int, cost: string, currency: string, billable: bool, snapshot: array<string, mixed>}
     */
    public function priceEvent(string $productId, UsageEvent $event): array
    {
        $at = $event->occurred_at ?? now();
        $model = $this->resolveModel($event->model_code_snapshot);
        $price = $this->resolvePrice($model, $at);
        $rule = $this->resolveRule($productId, $model->ulid, $event->feature_code, $at);

        $credits = $this->computeCredits($rule, $event);
        $cost = $this->computeCost($event->billing_unit, $price, $event);

        return [
            'model' => $model,
            'price' => $price,
            'rule' => $rule,
            'credits' => $credits,
            'cost' => $cost,
            'currency' => $price->currency,
            'billable' => $credits > 0,
            'snapshot' => [
                'event_id' => $event->ulid,
                'event_no' => $event->event_no,
                'event_seq' => $event->event_seq,
                'usage_status' => $event->usage_status,
                'model_code' => $event->model_code_snapshot,
                'model_id' => $model->ulid,
                'model_pricing_version_id' => $price->ulid,
                'model_pricing_version' => $price->version,
                'credit_pricing_rule_id' => $rule->ulid,
                'pricing_rule_version' => $rule->version,
                'billing_unit' => $event->billing_unit,
                'billing_mode' => $rule->billing_mode,
                'rounding_mode' => $rule->rounding_mode,
                'input_tokens' => $event->input_tokens,
                'output_tokens' => $event->output_tokens,
                'image_count' => $event->image_count,
                'video_seconds' => (string) $event->video_seconds,
                'call_count' => $event->call_count,
                'model_cost_amount' => $cost,
                'credit_amount' => $credits,
                'currency' => $price->currency,
            ],
        ];
    }

    /**
     * 对一个 reservation 下的全部用量事件做结算试算。
     *
     * @param  iterable<UsageEvent>  $events
     * @return array{items: list<array<string, mixed>>, actual_credits: int, model_cost_amount: string, currency: string}
     */
    public function trial(string $productId, iterable $events): array
    {
        $items = [];
        $actual = 0;
        $cost = '0.0000000000';
        $currency = 'CNY';

        foreach ($events as $event) {
            if ($event->status === UsageEventStatus::REJECTED->value) {
                continue;
            }

            $priced = $this->priceEvent($productId, $event);
            $items[] = $priced;
            $actual += $priced['credits'];
            $cost = bcadd($cost, $priced['cost'], 10);
            $currency = $priced['currency'];
        }

        return [
            'items' => $items,
            'actual_credits' => $actual,
            'model_cost_amount' => bcadd($cost, '0.0000000000', 10),
            'currency' => $currency,
        ];
    }

    /**
     * 计算模型成本（DECIMAL 字符串，保留 10 位小数）。
     */
    private function computeCost(string $billingUnit, ModelPricingVersion $price, UsageEvent $event): string
    {
        $cost = match ($billingUnit) {
            BillingUnit::TOKEN->value => bcadd(
                bcdiv(bcmul((string) $event->input_tokens, (string) $price->input_price_per_million, 10), '1000000', 10),
                bcdiv(bcmul((string) $event->output_tokens, (string) $price->output_price_per_million, 10), '1000000', 10),
                10,
            ),
            BillingUnit::IMAGE->value => bcmul((string) $event->image_count, (string) $price->image_price, 10),
            BillingUnit::SECOND->value => bcmul((string) $event->video_seconds, (string) $price->video_price_per_second, 10),
            BillingUnit::CALL->value => bcmul((string) $event->call_count, (string) $price->fixed_call_price, 10),
            BillingUnit::FIXED->value => (string) $price->fixed_call_price,
            default => '0',
        };

        return bcadd($cost, '0.0000000000', 10);
    }

    /**
     * 计算积分（整数）。
     */
    private function computeCredits(CreditPricingRule $rule, UsageEvent $event): int
    {
        $mode = BillingMode::tryFrom($rule->billing_mode);
        $rounding = RoundingMode::tryFrom($rule->rounding_mode) ?? RoundingMode::CEIL;

        $raw = match ($mode) {
            BillingMode::TOKEN => bcdiv(
                (string) ((int) $event->input_tokens * (int) $rule->input_credit_rate
                    + (int) $event->output_tokens * (int) $rule->output_credit_rate),
                '1000000',
                10,
            ),
            BillingMode::IMAGE => (string) ((int) $event->image_count * (int) $rule->image_credit_rate),
            BillingMode::VIDEO => bcmul((string) $event->video_seconds, (string) $rule->video_credit_rate, 10),
            BillingMode::CALL => (string) ((int) $event->call_count * (int) $rule->fixed_credits),
            BillingMode::FIXED => (string) (int) $rule->fixed_credits,
            default => '0',
        };

        $credits = $this->roundToInt($raw, $rounding);

        $hasUsage = ((int) $event->input_tokens + (int) $event->output_tokens
            + (int) $event->image_count + (int) $event->call_count) > 0
            || bccomp((string) $event->video_seconds, '0', 4) > 0;

        $fixedMode = $mode === BillingMode::CALL || $mode === BillingMode::FIXED;

        if (($hasUsage || $fixedMode) && $credits < (int) $rule->minimum_credits) {
            $credits = (int) $rule->minimum_credits;
        }

        return max(0, $credits);
    }

    /**
     * 按规则将十进制字符串舍入为整数积分。
     */
    public function roundToInt(string $value, RoundingMode $mode): int
    {
        if (bccomp($value, '0', 10) <= 0) {
            return 0;
        }

        $truncated = (int) bcadd($value, '0', 0);
        if (bccomp($value, (string) $truncated, 10) === 0) {
            return $truncated;
        }

        return match ($mode) {
            RoundingMode::CEIL => $truncated + 1,
            RoundingMode::FLOOR => $truncated,
            RoundingMode::HALF_UP => (int) bcadd($value, '0.5', 0),
        };
    }
}
