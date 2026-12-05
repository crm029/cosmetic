<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class Order extends Model {
 protected $fillable=['user_id','coupon_id','coupon_code','discount_amount','shipping_method','delivery_option_id','delivery_option_name','delivery_option_description','order_number','customer_name','mobile','email','shipping_address','subtotal','shipping_amount','total','status','payment_status','payment_authority','payment_gateway_environment','payment_gateway_merchant_id','payment_ref_id','paid_at','refund_ref_id','refund_note','refunded_at','stock_deducted_at','sms_sent_at','sms_claimed_at','processing_sms_sent_at','processing_sms_claimed_at','shipping_handoff_sms_sent_at','shipping_handoff_sms_claimed_at','shipment_sms_claimed_at','delivery_sms_sent_at','delivery_sms_claimed_at','shipping_carrier','tracking_code','shipped_at','delivered_at','shipment_sms_sent_at','notes','payment_method','payment_channel','receipt_path','receipt_status','receipt_reviewed_by','receipt_reviewed_at','receipt_review_note','seller_user_id'];
 protected function casts(): array { return ['subtotal'=>'integer','shipping_amount'=>'integer','total'=>'integer','paid_at'=>'datetime','receipt_reviewed_at'=>'datetime','payment_gateway_merchant_id'=>'encrypted','refunded_at'=>'datetime','stock_deducted_at'=>'datetime','sms_sent_at'=>'datetime','processing_sms_sent_at'=>'datetime','processing_sms_claimed_at'=>'datetime','shipping_handoff_sms_sent_at'=>'datetime','shipping_handoff_sms_claimed_at'=>'datetime','shipped_at'=>'datetime','delivered_at'=>'datetime','shipment_sms_sent_at'=>'datetime','sms_claimed_at'=>'datetime','shipment_sms_claimed_at'=>'datetime','delivery_sms_sent_at'=>'datetime','delivery_sms_claimed_at'=>'datetime']; }
 public function items(): HasMany { return $this->hasMany(OrderItem::class); }
 public function user(): BelongsTo { return $this->belongsTo(User::class); }
 public function statusHistory(): HasMany { return $this->hasMany(OrderStatusHistory::class)->with('admin')->latest(); }
}