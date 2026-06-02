import React, { useMemo } from "react";
import { useLocation } from "react-router-dom";
import { useQuery } from "@tanstack/react-query";
import GLJournalEntriesPage from "../../../../components/GLJournalEntries/GLJournalEntriesPage";
import { getWorkOrders } from "../../../../api/WorkOrders/WorkOrderApi";
import { getJournals } from "../../../../api/Journals/JournalApi";
import { getChartMasters } from "../../../../api/GLAccounts/ChartMasterApi";
import { getSysPrefs } from "../../../../api/OrganizationSettings/SysPrefsApi";
import { chartByCodeMap, pairGlLines, prefValue } from "../../../../utils/glJournalLinesCore";

export default function ViewGLJournalEntry() {
  const { state } = useLocation();
  const { reference } = (state as Record<string, unknown>) || {};
  const displayRef = reference ? String(reference) : "";

  const { data: workOrders = [] } = useQuery({ queryKey: ["workOrders"], queryFn: getWorkOrders });
  const { data: journals = [] } = useQuery({ queryKey: ["journals"], queryFn: getJournals });
  const { data: chartMasters = [] } = useQuery({ queryKey: ["chartMasters"], queryFn: getChartMasters });
  const { data: sysPrefs = [] } = useQuery({ queryKey: ["sysPrefs"], queryFn: getSysPrefs });

  const workOrder = useMemo(() => {
    if (!displayRef) return null;
    return (workOrders || []).find((w: any) => {
      const ref = String(w.wo_ref ?? w.reference ?? "").trim();
      return ref === displayRef || ref.includes(displayRef) || displayRef.includes(ref);
    });
  }, [workOrders, displayRef]);

  const groups = useMemo(() => {
    const chartByCode = chartByCodeMap(chartMasters);
    const inventory = prefValue(sysPrefs, "inventoryAccount", "1510");
    const wip = prefValue(sysPrefs, "workInProgressAccount", inventory);
    const mfgVar = prefValue(sysPrefs, "manufacturingVarianceAccount", "5020");
    const refKey = String(displayRef || "").trim();
    const linesByGroup: any[] = [];

    (journals || []).forEach((j: any) => {
      const jRef = String(j.reference ?? j.source_ref ?? "").trim();
      if (!refKey) return;
      if (!jRef || !(jRef === refKey || jRef.includes(refKey) || refKey.includes(jRef))) return;

      const transType = Number(j.type);
      const transNo = Number(j.trans_no);
      const amount = Math.abs(Number(j.amount) || 0);
      if (amount <= 0) return;

      const tranDate = j.tran_date ? String(j.tran_date).split("T")[0] : "";
      const transactionLabel = `Work Order Journal #${transNo}`;

      const lines = pairGlLines({
        journalDate: tranDate,
        transaction: transactionLabel,
        debitAccount: inventory,
        creditAccount: transType === 0 ? mfgVar : wip,
        amount,
        memo: jRef || "Manufacturing transaction",
        chartByCode,
      });

      if (lines.length > 0) {
        linesByGroup.push({
          transType,
          transNo,
          reference: jRef,
          tranDate,
          title: transactionLabel,
          lines,
        });
      }
    });

    return linesByGroup;
  }, [journals, chartMasters, sysPrefs, displayRef]);

  return (
    <GLJournalEntriesPage
      breadcrumbs={[
        { title: "Manufacturing", href: "/manufacturing" },
        { title: "Transactions", href: "/manufacturing/transactions" },
        { title: "GL Journal Entries" },
      ]}
      pageTitle={displayRef ? `Work Order GL Journal Entries — ${displayRef}` : "Work Order GL Journal Entries"}
      reference={displayRef || undefined}
      transactionDate={workOrder?.date ? String(workOrder.date).split("T")[0] : undefined}
      transNo={workOrder?.id ?? workOrder?.wo_id}
      transTypeLabel="Manufacturing Work Order"
      groups={groups}
      emptyMessage="No GL journal entries were found for this manufacturing work order."
    />
  );
}
