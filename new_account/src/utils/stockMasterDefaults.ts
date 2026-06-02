/** GL account helpers for stock_master (inventory item) create/update — FrontAccounting-style category defaults */

export type ItemCategoryGlDefaults = {
  salesAccount?: string;
  cogsAccount?: string;
  inventoryAccount?: string;
  inventoryAdjustmentAccount?: string;
  wipAccount?: string;
  itemTaxType?: string;
  unitOfMeasure?: string;
  itemType?: string;
};

export function glAccountsFromCategory(category: Record<string, unknown> | undefined): ItemCategoryGlDefaults {
  if (!category) return {};
  return {
    salesAccount: String(category.dflt_sales_act ?? ""),
    cogsAccount: String(category.dflt_cogs_act ?? ""),
    inventoryAccount: String(category.dflt_inventory_act ?? ""),
    inventoryAdjustmentAccount: String(category.dflt_adjustment_act ?? ""),
    wipAccount: String(category.dflt_wip_act ?? ""),
    itemTaxType:
      category.dflt_tax_type != null ? String(category.dflt_tax_type) : undefined,
    unitOfMeasure: category.dflt_units != null ? String(category.dflt_units) : undefined,
    itemType: category.dflt_mb_flag != null ? String(category.dflt_mb_flag) : undefined,
  };
}

/** Pick an account that exists in chart_master, trying preferred codes in order */
export function resolveAccountCode(
  chartMasters: { account_code: string }[],
  current: string,
  fallbacks: (string | undefined | null)[]
): string {
  const candidates = [current, ...fallbacks].filter(
    (c): c is string => !!c && String(c).trim() !== ""
  );
  for (const code of candidates) {
    if (chartMasters.some((a) => a.account_code === code)) return code;
  }
  return chartMasters[0]?.account_code ?? current ?? "";
}

export type ItemGlFormAccounts = {
  salesAccount: string;
  inventoryAccount: string;
  cogsAccount: string;
  inventoryAdjustmentAccount: string;
  wipAccount: string;
};

export function resolveItemGlAccounts(
  form: ItemGlFormAccounts,
  chartMasters: { account_code: string }[],
  category?: Record<string, unknown>
): ItemGlFormAccounts {
  const cat = glAccountsFromCategory(category);
  return {
    salesAccount: resolveAccountCode(chartMasters, form.salesAccount, [
      cat.salesAccount,
      "4010",
      "2000",
    ]),
    inventoryAccount: resolveAccountCode(chartMasters, form.inventoryAccount, [
      cat.inventoryAccount,
      "1510",
      "1100",
    ]),
    cogsAccount: resolveAccountCode(chartMasters, form.cogsAccount, [
      cat.cogsAccount,
      "5010",
      "2315",
    ]),
    inventoryAdjustmentAccount: resolveAccountCode(chartMasters, form.inventoryAdjustmentAccount, [
      cat.inventoryAdjustmentAccount,
      "5040",
      "2214",
    ]),
    wipAccount: resolveAccountCode(chartMasters, form.wipAccount, [
      cat.wipAccount,
      "2200",
      "1530",
      form.inventoryAccount,
      cat.inventoryAccount,
      form.cogsAccount,
    ]),
  };
}
