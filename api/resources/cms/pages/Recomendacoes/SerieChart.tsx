import {
    Area,
    AreaChart,
    CartesianGrid,
    Legend,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from "recharts";
import { SerieDia } from "./funil";

interface SerieChartProps {
    serie: SerieDia[];
    height?: number;
}

// Mesma paleta do funil (FunilBar) pra leitura consistente entre as duas visões.
const SERIES = [
    { chave: "disparo", nome: "Disparo", cor: "#6c6c6c" },
    { chave: "servida", nome: "Servida", cor: "#1376da" },
    { chave: "vista", nome: "Vista", cor: "#ff870f" },
    { chave: "conversao", nome: "Conversão", cor: "#52e052" },
] as const;

// "2026-07-03" -> "03/07" (rótulo curto do eixo X).
const rotuloDia = (dia: string): string => {
    const [, mes, d] = dia.split("-");
    return `${d}/${mes}`;
};

export const SerieChart = ({ serie, height = 280 }: SerieChartProps) => {
    const dados = serie.map((dia) => ({ ...dia, rotulo: rotuloDia(dia.dia) }));

    return (
        <ResponsiveContainer width="100%" height={height}>
            <AreaChart
                data={dados}
                margin={{ top: 8, right: 12, left: -12, bottom: 0 }}
            >
                <defs>
                    {SERIES.map((s) => (
                        <linearGradient
                            key={s.chave}
                            id={`grad-${s.chave}`}
                            x1="0"
                            y1="0"
                            x2="0"
                            y2="1"
                        >
                            <stop
                                offset="5%"
                                stopColor={s.cor}
                                stopOpacity={0.28}
                            />
                            <stop
                                offset="95%"
                                stopColor={s.cor}
                                stopOpacity={0}
                            />
                        </linearGradient>
                    ))}
                </defs>
                <CartesianGrid strokeDasharray="3 3" stroke="#F2F2F2" />
                <XAxis
                    dataKey="rotulo"
                    tick={{ fontSize: 12, fill: "#6c6c6c" }}
                    tickLine={false}
                    axisLine={{ stroke: "#d7d7d7" }}
                />
                <YAxis
                    allowDecimals={false}
                    tick={{ fontSize: 12, fill: "#6c6c6c" }}
                    tickLine={false}
                    axisLine={false}
                    width={40}
                />
                <Tooltip
                    contentStyle={{
                        borderRadius: 10,
                        border: "1px solid #d7d7d7",
                        fontSize: 13,
                    }}
                />
                <Legend
                    iconType="circle"
                    wrapperStyle={{ fontSize: 12, paddingTop: 8 }}
                />
                {SERIES.map((s) => (
                    <Area
                        key={s.chave}
                        type="monotone"
                        dataKey={s.chave}
                        name={s.nome}
                        stroke={s.cor}
                        strokeWidth={2}
                        fill={`url(#grad-${s.chave})`}
                        dot={false}
                        activeDot={{ r: 4 }}
                        isAnimationActive={false}
                    />
                ))}
            </AreaChart>
        </ResponsiveContainer>
    );
};
