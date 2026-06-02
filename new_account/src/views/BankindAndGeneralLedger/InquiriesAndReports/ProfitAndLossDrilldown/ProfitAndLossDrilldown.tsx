import React, { useState, useMemo, useEffect } from "react";
import {
  Box,
  Button,
  Stack,
  Table,
  TableBody,
  TableCell,
  TableContainer,
  TableHead,
  TableRow,
  Paper,
  TextField,
  Grid,
  Theme,
  MenuItem,
  Alert,
  Typography,
} from "@mui/material";
import ArrowBackIcon from "@mui/icons-material/ArrowBack";
import { useNavigate } from "react-router-dom";
import { useQuery } from "@tanstack/react-query";
import Breadcrumb from "../../../../components/BreadCrumb";
import PageTitle from "../../../../components/PageTitle";
import theme from "../../../../theme";
import api from "../../../../api/apiClient";
import { getFriendlyApiErrorMessage } from "../../../../utils/apiErrorMessage";
import DimensionSelect from "../../../../components/DimensionSelect";
import { useFiscalYearFormDefaults } from "../../../../hooks/useFiscalYearFormDefaults";

interface PlRow {
  id: string;
  groupAccountName: string;
  period: string;
  compareValue: string;
  achievePercent: string;
}

const INCOME_TYPES = new Set(["8", "9"]);
const COST_TYPES = new Set(["10", "11", "12"]);

function formatAmount(value: unknown): string {
  const num = Number(value);
  if (!Number.isFinite(num) || Math.abs(num) < 0.001) {
    return "0.00";
  }
  return num.toFixed(2);
}

function hasActivity(period: unknown, compareValue: unknown): boolean {
  const periodNum = Number(period);
  const compareNum = Number(compareValue);
  return (
    (Number.isFinite(periodNum) && Math.abs(periodNum) > 0.001) ||
    (Number.isFinite(compareNum) && Math.abs(compareNum) > 0.001)
  );
}

export default function ProfitAndLossDrilldown() {
  const navigate = useNavigate();

  const [fromDate, setFromDate] = useState("");
  const [toDate, setToDate] = useState("");
  const [compareTo, setCompareTo] = useState("Accumulated");
  const [dimension, setDimension] = useState("");
  const [hasSearched, setHasSearched] = useState(false);
  const [dateError, setDateError] = useState("");
  const fyDefaults = useFiscalYearFormDefaults();

  useEffect(() => {
    if (fyDefaults.isLoading || hasSearched) {
      return;
    }
    setFromDate((prev) => prev || fyDefaults.startDate);
    setToDate((prev) => prev || fyDefaults.endDate);
  }, [fyDefaults.isLoading, fyDefaults.startDate, fyDefaults.endDate, hasSearched]);

  const compareToOptions = [
    { value: "Accumulated", label: "Accumulated" },
    { value: "Period Y-1", label: "Period Y-1" },
  ];

  const { data: apiRows = [], isLoading, isError, error, refetch } = useQuery({
    queryKey: ["profitAndLoss", fromDate, toDate, compareTo, dimension],
    queryFn: async () => {
      const response = await api.post(
        "/profit-loss/search",
        { fromDate, toDate, compareTo, dimension },
        { skipErrorDialog: true } as Record<string, unknown>
      );
      return response.data || [];
    },
    enabled: false,
  });

  const handleShow = async () => {
    if (!fromDate || !toDate) {
      setDateError("From and To dates are required.");
      setHasSearched(false);
      return;
    }
    if (fromDate > toDate) {
      setDateError("From date cannot be after To date.");
      setHasSearched(false);
      return;
    }

    setDateError("");
    setHasSearched(true);
    await refetch();
  };

  const { incomeData, costsData } = useMemo(() => {
    const income: PlRow[] = [];
    const costs: PlRow[] = [];

    (apiRows as Record<string, unknown>[]).forEach((item, index) => {
      if (!hasActivity(item.period, item.compareValue)) {
        return;
      }

      const row: PlRow = {
        id: String(item.account_code ?? index + 1),
        groupAccountName: String(item.groupAccountName ?? ""),
        period: formatAmount(item.period),
        compareValue: formatAmount(item.compareValue),
        achievePercent: String(item.achievePercent ?? "0.00%"),
      };

      const acctType = String(item.account_type ?? "");
      if (INCOME_TYPES.has(acctType)) {
        income.push(row);
      } else if (COST_TYPES.has(acctType)) {
        costs.push(row);
      }
    });

    return { incomeData: income, costsData: costs };
  }, [apiRows]);

  const totalIncomePeriod = incomeData.reduce((sum, item) => sum + (parseFloat(item.period) || 0), 0);
  const totalIncomeCompare = incomeData.reduce((sum, item) => sum + (parseFloat(item.compareValue) || 0), 0);
  const totalIncomeAchieve =
    totalIncomeCompare > 0
      ? ((totalIncomePeriod / totalIncomeCompare) * 100).toFixed(2) + "%"
      : "0.00%";

  const totalCostsPeriod = costsData.reduce((sum, item) => sum + (parseFloat(item.period) || 0), 0);
  const totalCostsCompare = costsData.reduce((sum, item) => sum + (parseFloat(item.compareValue) || 0), 0);
  const totalCostsAchieve =
    totalCostsCompare > 0
      ? ((totalCostsPeriod / totalCostsCompare) * 100).toFixed(2) + "%"
      : "0.00%";

  const calculatedReturnPeriod = totalIncomePeriod - totalCostsPeriod;
  const calculatedReturnCompare = totalIncomeCompare - totalCostsCompare;
  const calculatedReturnAchieve =
    calculatedReturnCompare > 0
      ? ((calculatedReturnPeriod / calculatedReturnCompare) * 100).toFixed(2) + "%"
      : "0.00%";

  const hasResults = incomeData.length > 0 || costsData.length > 0;

  return (
    <Stack spacing={2}>
      <Box
        sx={{
          padding: theme.spacing(2),
          boxShadow: 2,
          borderRadius: 1,
          display: "flex",
          justifyContent: "space-between",
          alignItems: "center",
          flexWrap: "wrap",
        }}
      >
        <Box>
          <PageTitle title="Profit and Loss Drilldown" />
          <Breadcrumb
            breadcrumbs={[
              { title: "Home", href: "/home" },
              { title: "Profit and Loss Drilldown" },
            ]}
          />
        </Box>

        <Button variant="outlined" startIcon={<ArrowBackIcon />} onClick={() => navigate(-1)}>
          Back
        </Button>
      </Box>

      <Paper sx={{ p: 2, borderRadius: 2 }}>
        <Grid container spacing={2}>
          <Grid item xs={12} sm={2}>
            <TextField
              fullWidth
              size="small"
              label="From"
              type="date"
              value={fromDate}
              onChange={(e) => {
                setFromDate(e.target.value);
                setDateError("");
                setHasSearched(false);
              }}
              InputLabelProps={{ shrink: true }}
              required
              error={!!dateError && !fromDate}
            />
          </Grid>

          <Grid item xs={12} sm={2}>
            <TextField
              fullWidth
              size="small"
              label="To"
              type="date"
              value={toDate}
              onChange={(e) => {
                setToDate(e.target.value);
                setDateError("");
                setHasSearched(false);
              }}
              InputLabelProps={{ shrink: true }}
              required
              error={!!dateError && !toDate}
            />
          </Grid>

          <Grid item xs={12} sm={3}>
            <TextField
              select
              fullWidth
              size="small"
              label="Compare To"
              value={compareTo}
              onChange={(e) => {
                setCompareTo(e.target.value);
                setHasSearched(false);
              }}
            >
              {compareToOptions.map((option) => (
                <MenuItem key={option.value} value={option.value}>
                  {option.label}
                </MenuItem>
              ))}
            </TextField>
          </Grid>

          <Grid item xs={12} sm={3}>
            <DimensionSelect
              label="Dimension"
              value={dimension}
              onChange={(value) => {
                setDimension(value);
                setHasSearched(false);
              }}
              emptyLabel="All dimensions"
            />
          </Grid>

          <Grid item xs={12} sm={2}>
            <Button
              variant="contained"
              onClick={() => void handleShow()}
              disabled={isLoading}
              sx={{ height: "40px", width: "100%" }}
            >
              {isLoading ? "Loading..." : "Show"}
            </Button>
          </Grid>
        </Grid>

        {dateError && (
          <Alert severity="warning" sx={{ mt: 2 }}>
            {dateError}
          </Alert>
        )}

        {!fyDefaults.isLoading && fyDefaults.label && (
          <Alert severity="info" sx={{ mt: 2 }}>
            Active fiscal year: {fyDefaults.label} ({fyDefaults.fiscalYearFrom} to {fyDefaults.fiscalYearTo})
          </Alert>
        )}
      </Paper>

      {isError && (
        <Alert severity="error">{getFriendlyApiErrorMessage(error)}</Alert>
      )}

      {!hasSearched && !isLoading && (
        <Paper sx={{ p: 3, borderRadius: 2 }}>
          <Typography color="text.secondary" align="center">
            Select a date range and click Show to load profit and loss data.
          </Typography>
        </Paper>
      )}

      {hasSearched && !isLoading && !isError && !hasResults && (
        <Paper sx={{ p: 3, borderRadius: 2 }}>
          <Typography color="text.secondary" align="center">
            No profit and loss activity found for the selected period
            {fromDate && toDate ? ` (${fromDate} to ${toDate})` : ""}.
          </Typography>
        </Paper>
      )}

      {hasSearched && hasResults && (
        <TableContainer component={Paper} sx={{ p: 1 }}>
          <Table>
            <TableHead sx={{ backgroundColor: "var(--pallet-lighter-blue)" }}>
              <TableRow>
                <TableCell
                  colSpan={4}
                  align="center"
                  sx={{ fontWeight: "bold", fontSize: "1.2em", borderBottom: "2px solid #e0e0e0" }}
                >
                  Income
                </TableCell>
              </TableRow>
              <TableRow>
                <TableCell align="center" sx={{ fontWeight: "bold", borderRight: "1px solid #e0e0e0" }}>
                  Group/Account Name
                </TableCell>
                <TableCell align="center" sx={{ fontWeight: "bold", borderRight: "1px solid #e0e0e0" }}>
                  Period
                </TableCell>
                <TableCell align="center" sx={{ fontWeight: "bold", borderRight: "1px solid #e0e0e0" }}>
                  {compareTo}
                </TableCell>
                <TableCell align="center" sx={{ fontWeight: "bold" }}>
                  Achieve %
                </TableCell>
              </TableRow>
            </TableHead>

            <TableBody>
              {incomeData.map((row) => (
                <TableRow key={row.id} hover>
                  <TableCell sx={{ borderRight: "1px solid #e0e0e0" }}>{row.groupAccountName}</TableCell>
                  <TableCell align="right" sx={{ borderRight: "1px solid #e0e0e0" }}>
                    {row.period}
                  </TableCell>
                  <TableCell align="right" sx={{ borderRight: "1px solid #e0e0e0" }}>
                    {row.compareValue}
                  </TableCell>
                  <TableCell align="right">{row.achievePercent}</TableCell>
                </TableRow>
              ))}

              <TableRow sx={{ backgroundColor: "#e8eaf6" }}>
                <TableCell
                  sx={{
                    fontWeight: "bold",
                    borderRight: "1px solid #e0e0e0",
                    fontSize: "1.1em",
                    color: "#3f51b5",
                  }}
                >
                  Total Income
                </TableCell>
                <TableCell
                  align="right"
                  sx={{
                    fontWeight: "bold",
                    borderRight: "1px solid #e0e0e0",
                    fontSize: "1.1em",
                    color: "#3f51b5",
                  }}
                >
                  {totalIncomePeriod.toFixed(2)}
                </TableCell>
                <TableCell
                  align="right"
                  sx={{
                    fontWeight: "bold",
                    borderRight: "1px solid #e0e0e0",
                    fontSize: "1.1em",
                    color: "#3f51b5",
                  }}
                >
                  {totalIncomeCompare.toFixed(2)}
                </TableCell>
                <TableCell align="right" sx={{ fontWeight: "bold", fontSize: "1.1em", color: "#3f51b5" }}>
                  {totalIncomeAchieve}
                </TableCell>
              </TableRow>

              <TableRow sx={{ backgroundColor: "var(--pallet-lighter-blue)" }}>
                <TableCell
                  colSpan={4}
                  align="center"
                  sx={{ fontWeight: "bold", fontSize: "1.2em", borderBottom: "2px solid #e0e0e0" }}
                >
                  Costs
                </TableCell>
              </TableRow>
              <TableRow sx={{ backgroundColor: "var(--pallet-lighter-blue)" }}>
                <TableCell align="center" sx={{ fontWeight: "bold", borderRight: "1px solid #e0e0e0" }}>
                  Group/Account Name
                </TableCell>
                <TableCell align="center" sx={{ fontWeight: "bold", borderRight: "1px solid #e0e0e0" }}>
                  Period
                </TableCell>
                <TableCell align="center" sx={{ fontWeight: "bold", borderRight: "1px solid #e0e0e0" }}>
                  {compareTo}
                </TableCell>
                <TableCell align="center" sx={{ fontWeight: "bold" }}>
                  Achieve %
                </TableCell>
              </TableRow>

              {costsData.map((row) => (
                <TableRow key={row.id} hover>
                  <TableCell sx={{ borderRight: "1px solid #e0e0e0" }}>{row.groupAccountName}</TableCell>
                  <TableCell align="right" sx={{ borderRight: "1px solid #e0e0e0" }}>
                    {row.period}
                  </TableCell>
                  <TableCell align="right" sx={{ borderRight: "1px solid #e0e0e0" }}>
                    {row.compareValue}
                  </TableCell>
                  <TableCell align="right">{row.achievePercent}</TableCell>
                </TableRow>
              ))}

              <TableRow sx={{ backgroundColor: "#e8eaf6" }}>
                <TableCell
                  sx={{
                    fontWeight: "bold",
                    borderRight: "1px solid #e0e0e0",
                    fontSize: "1.1em",
                    color: "#3f51b5",
                  }}
                >
                  Total Costs
                </TableCell>
                <TableCell
                  align="right"
                  sx={{
                    fontWeight: "bold",
                    borderRight: "1px solid #e0e0e0",
                    fontSize: "1.1em",
                    color: "#3f51b5",
                  }}
                >
                  {totalCostsPeriod.toFixed(2)}
                </TableCell>
                <TableCell
                  align="right"
                  sx={{
                    fontWeight: "bold",
                    borderRight: "1px solid #e0e0e0",
                    fontSize: "1.1em",
                    color: "#3f51b5",
                  }}
                >
                  {totalCostsCompare.toFixed(2)}
                </TableCell>
                <TableCell align="right" sx={{ fontWeight: "bold", fontSize: "1.1em", color: "#3f51b5" }}>
                  {totalCostsAchieve}
                </TableCell>
              </TableRow>

              <TableRow sx={{ backgroundColor: "#fff3e0", borderTop: "3px solid black" }}>
                <TableCell
                  sx={{
                    fontWeight: "bold",
                    borderRight: "1px solid #e0e0e0",
                    fontSize: "1.1em",
                    color: "black",
                  }}
                >
                  Calculated Return
                </TableCell>
                <TableCell
                  align="right"
                  sx={{
                    fontWeight: "bold",
                    borderRight: "1px solid #e0e0e0",
                    fontSize: "1.1em",
                    color: "black",
                  }}
                >
                  {calculatedReturnPeriod.toFixed(2)}
                </TableCell>
                <TableCell
                  align="right"
                  sx={{
                    fontWeight: "bold",
                    borderRight: "1px solid #e0e0e0",
                    fontSize: "1.1em",
                    color: "black",
                  }}
                >
                  {calculatedReturnCompare.toFixed(2)}
                </TableCell>
                <TableCell align="right" sx={{ fontWeight: "bold", fontSize: "1.1em", color: "black" }}>
                  {calculatedReturnAchieve}
                </TableCell>
              </TableRow>
            </TableBody>
          </Table>
        </TableContainer>
      )}
    </Stack>
  );
}
