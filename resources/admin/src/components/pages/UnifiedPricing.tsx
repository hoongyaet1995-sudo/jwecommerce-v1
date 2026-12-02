import React,{useState} from 'react';
import type {PageSection} from '../../types';
import {pricingActionHref,pricingAmount,pricingCellText,resolveUnifiedPricing,type PricingPlan,type PricingRow,type PricingSection} from '../../cms/unifiedPricing';
import {typographyStyle} from '../../cms/inspectorCapabilities';
import {saasAction} from '../../cms/saasPackages';
import './ConnectedNative.css';
import './UnifiedPricing.css';
import {SectionEyebrow} from './SectionEyebrow';
import {onColor} from '../../cms/pageStyle';
import {usePricingBilling} from '../../cms/pricingBilling';
const integrationFeatures: Record<string, {title?: string; description?: string; iconDirectory?: string; icons: [string, string][]}> = {
 'TikTok Shop, Shopee and Lazada integration': {
  icons: [['TikTok Shop', 'apps_tiktok-id-sq2.png'], ['Shopee', 'apps_shopee-my-sq.png'], ['Lazada', 'apps_lazada-id-sq.png']],
 },
 'AI Auto Reply': {
  iconDirectory: '/marketing-studio/crm-email/images/social/brand/',
  icons: [['Facebook', 'facebook.png'], ['Instagram', 'instagram.png'], ['TikTok', 'tiktok.png'], ['WhatsApp', 'whatsapp.png']],
 },
 'Payment gateway integration': {
  icons: [['Billplz', 'billplz.png'], ['PayPal', 'paypal_express.png'], ['Stripe', 'stripe.png']],
 },
 'Shipping integration Connected directly to your courier account': {
  title: 'Shipping integration',
  description: 'Connect your supported EasyParcel account.',
  icons: [['EasyParcel', 'easyparcel.png']],
 },
};

function pricingFeature(row: PricingRow, billing: 'monthly'|'yearly') {
 if (billing === 'yearly' && row.source === 'price' && row.title === 'Monthly subscription') return 'Annual subscription';
 const feature = integrationFeatures[row.title];
 if (!feature) return row.title;
 return <>{feature.title ?? row.title}{feature.description && <small className="plan-integration-description">{feature.description}</small>}<span className="plan-marketplace-icons">{feature.icons.map(([name,file]) => <img key={name} src={(feature.iconDirectory ?? '/cms/connected/assets/integration/') + file} alt={name} width="28" height="28" loading="lazy"/>)}</span></>;
}

function pricingValue(row: PricingRow, plan: PricingPlan, billing: 'monthly'|'yearly', currency: string) {
 const cell = row.cells[plan.id];
 if (row.source !== 'price' && row.source !== 'renewal' && !cell?.value) {
  if (cell?.type === 'available') return <span className="plan-included" role="img" aria-label="Included">✔</span>;
  if (cell?.type === 'unavailable') return <span className="plan-excluded" role="img" aria-label="Not included">–</span>;
 }
 return pricingCellText(row, plan, billing, currency);
}

export function UnifiedPricing({section:s,sections=[],editing=false,pageKey='page'}:{section:PricingSection;sections?:PageSection[];editing?:boolean;pageKey?:string}){
 const [selected,setSelected]=useState('');const facts=resolveUnifiedPricing(s,sections);const [billing,setBilling]=usePricingBilling(pageKey,facts?.sourceId??s.id,facts?.billing??'monthly');if(!facts)return null;
 const authoredSurface=s.surface!==undefined||s.colorOverrides?.includes('customBgColor');const paper=s.brandPalette?.paper??'#fff',ink=s.brandPalette?.ink??'#171a18',space=s.paddingY?({compact:48,normal:96,spacious:160}[s.paddingY]):undefined;
 const {plans,groups,currency}=facts,active=plans.some(p=>p.id===selected)?selected:plans[0]?.id;
 const comparisonActions = plans.map(plan => {
  const href = pricingActionHref(plan.linkUrl ?? '');
  return {plan, link: plan.buttonText && href ? (
   <a className="plan-comparison-action" href={href} aria-label={`${plan.buttonText} — ${plan.title}`} onClick={event => saasAction(event, href, editing)}>{plan.buttonText}</a>
  ) : null};
 });
 const hasComparisonActions = comparisonActions.some(({link}) => link !== null);
 const comparisonPrompt = <><strong>Ready to choose a plan?</strong><small>Ask our team for the full scope.</small></>;
 const activeAction = comparisonActions.find(({plan}) => plan.id === active)?.link;
 if(facts.status==='missing-source')return editing?<p role="status">Choose an available pricing section in Content.</p>:null;
 return <div className="jw-unified-pricing ecommerce-page" data-unified-pricing data-pricing-spacing={s.paddingY??'source'} style={{backgroundColor:authoredSurface?(s.customColors?.customBgColor??paper):paper,color:authoredSurface?(s.customColors?.titleColor??ink):ink,'--pricing-space':`${space??190}px`,'--pricing-mobile-space':`${space??95}px`,'--pricing-paper':s.brandPalette?.paper??'#fff','--pricing-ink':s.brandPalette?.ink??'#171a18','--pricing-contrast':s.brandPalette?.contrast??'#0d1b18','--pricing-contrast-ink':onColor(s.brandPalette?.contrast??'#0d1b18'),'--pricing-accent':s.brandPalette?.accent??'#c1f17d'} as React.CSSProperties}><div className="pricing-content"><header className="narrow-heading"><SectionEyebrow section={s}/><h2 data-cms-text="title" style={typographyStyle(s,'title')}>{s.title}</h2>{s.content&&<p data-cms-text="content" style={typographyStyle(s,'content')}>{s.content}</p>}</header><div className="plan-billing-toggle">{(['monthly','yearly'] as const).map(value=><button key={value} type="button" className={billing===value?'is-active':''} aria-pressed={billing===value} onClick={()=>setBilling(value)}>{value==='monthly'?'Monthly':plans.some(p=>p.annualPrice!==undefined)?'Yearly':'Annual quote'}</button>)}</div>
 {s.pricingMatrix?.view==='cards'?<div className="pricing-grid">{plans.map(plan=>{const numeric=billing==='yearly'?plan.annualPrice!==undefined:plan.pricingMode!=='contact'&&plan.price!==undefined;const price=pricingAmount(plan,billing,currency),href=pricingActionHref(plan.linkUrl??'');return <article key={plan.id} data-cms-item={plan.id} data-plan-surface={plan.planSurface??'paper'} className={`plan-card ${plan.isHighlighted?'plan-card-popular':''} ${plan.planSurface==='contrast'?'plan-card-dark':''}`} >
 {plan.isHighlighted&&plan.highlightLabel&&<div className="popular-label">{plan.highlightLabel}</div>}<div className="plan-card-head"><span data-cms-text="itemTitle" style={typographyStyle(s,'itemTitle')}>{plan.title}</span><small data-cms-text="itemContent" style={typographyStyle(s,'itemContent')}>{plan.description}</small></div><div className="plan-price"><small>{numeric?currency:''}</small><strong style={numeric?undefined:{fontSize:'clamp(26px,3vw,42px)'}}>{numeric?price.slice(currency.length):price}</strong><span className="plan-price-period">{numeric?(billing==='yearly'?'/ year':plan.billingLabel):''}</span></div>{(billing==='yearly'?plan.annualNote:plan.monthlyNote)&&<em className="plan-billing-note">{billing==='yearly'?plan.annualNote:plan.monthlyNote}</em>}{plan.includesLabel&&<p className="plan-includes">{plan.includesLabel}</p>}<ul>{[...(plan.features??[]),...groups.flatMap(g=>g.rows.filter(r=>r.showInCards&&r.cells[plan.id]?.type!=='unavailable'&&(r.cells[plan.id]?.type==='available'||r.cells[plan.id]?.value?.trim())).map(r=>r.title))].map((label,i)=><li key={i} data-cms-text="itemContent" style={typographyStyle(s,'itemContent')}>{label}</li>)}</ul>{plan.buttonText&&href&&<a className="plan-button" data-cms-button-kind="button" data-cms-action="item" data-cms-item={plan.id} data-cms-button={plan.isHighlighted?'primary':'secondary'} href={href} onClick={e=>saasAction(e,href,editing)}>{plan.buttonText}</a>}</article>})}</div>:<><div className="plan-table-wrap"><table className="plan-table"><thead><tr><th scope="col">Feature</th>{plans.map(p=><th key={p.id} scope="col">{p.title}</th>)}</tr></thead><tbody>{groups.map(g=><React.Fragment key={g.id}><tr className="plan-category-row"><th colSpan={plans.length+1} scope="colgroup">{g.title}</th></tr>{g.rows.map(r=><tr key={r.id}><th scope="row" data-cms-text="itemTitle" style={typographyStyle(s,'itemTitle')}>{pricingFeature(r,billing)}</th>{plans.map(p=><td key={p.id} className={r.cells[p.id]?.type==='unavailable'?'is-unavailable':''} data-cms-text="itemContent" style={typographyStyle(s,'itemContent')}>{pricingValue(r,p,billing,currency)}</td>)}</tr>)}</React.Fragment>)}</tbody>{hasComparisonActions && <tfoot><tr className="plan-action-row"><th scope="row">{comparisonPrompt}</th>{comparisonActions.map(({plan, link}) => <td key={plan.id}>{link}</td>)}</tr></tfoot>}</table></div><div className="mobile-plan-comparison"><div className="mobile-plan-switcher" role="tablist" aria-label="Choose a plan to compare">{plans.map(p=><button key={p.id} type="button" role="tab" aria-selected={active===p.id} className={active===p.id?'is-active':''} onClick={()=>setSelected(p.id)}>{p.title}</button>)}</div>{groups.map(g=><section className="mobile-plan-group" key={g.id}><h3>{g.title}</h3>{g.rows.map(r=><div className="mobile-plan-feature-row" key={r.id}><div className="mobile-plan-feature-name">{pricingFeature(r,billing)}</div><div className="mobile-plan-feature-value">{plans.filter(p=>p.id===active).map(p=><React.Fragment key={p.id}>{pricingValue(r,p,billing,currency)}</React.Fragment>)}</div></div>)}</section>)}{activeAction && <div className="plan-action-row mobile-plan-action"><div>{comparisonPrompt}</div>{activeAction}</div>}</div></>}
 </div></div>;
}
